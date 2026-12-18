<?php

namespace App\Console\Commands;

use App\Enums\BehaviorEventType;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DemoUser extends Command
{
    protected $signature = 'app:demo-user
        {--persona=tech_enthusiast : Persona type (tech_enthusiast, fashionista, fitness_buff, bookworm, homemaker, parent, beauty_lover, explorer)}
        {--behaviors=15 : Number of initial behaviors to create}
        {--email= : Custom email (default: auto-generated unique)}';

    protected $description = 'Create a demo user with focused behaviors for presentation';

    private array $personas = [
        'tech_enthusiast' => [
            'categories' => ['Smartphones & Accessories', 'Laptops & Computers', 'Audio & Headphones', 'Cameras & Photography', 'Smart Home Devices'],
            'label'      => 'Electronics',
        ],
        'fashionista' => [
            'categories' => ["Women's Fashion", "Men's Fashion", 'Shoes & Footwear', 'Accessories & Jewelry', 'Makeup'],
            'label'      => 'Clothing & Fashion',
        ],
        'fitness_buff' => [
            'categories' => ['Fitness Equipment', 'Sports Clothing', 'Vitamins & Supplements', 'Outdoor Recreation', 'Cycling'],
            'label'      => 'Sports & Fitness',
        ],
        'bookworm' => [
            'categories' => ['Fiction', 'Non-Fiction', 'Educational', 'Comics & Graphic Novels'],
            'label'      => 'Books & Media',
        ],
        'homemaker' => [
            'categories' => ['Furniture', 'Kitchen Appliances', 'Bedding & Bath', 'Home Decor', 'Lighting'],
            'label'      => 'Home & Kitchen',
        ],
        'parent' => [
            'categories' => ["Kids' Clothing", 'Educational', 'Home Decor', 'Kitchen Appliances', 'Bedding & Bath'],
            'label'      => 'Family & Kids',
        ],
        'beauty_lover' => [
            'categories' => ['Skincare', 'Haircare', 'Makeup', 'Vitamins & Supplements', 'Accessories & Jewelry'],
            'label'      => 'Beauty & Health',
        ],
        'explorer' => [
            'categories' => ['Outdoor Recreation', 'Cycling', 'Cameras & Photography', 'Sports Clothing', 'Fitness Equipment'],
            'label'      => 'Outdoor & Adventure',
        ],
    ];

    public function handle(): int
    {
        $persona = $this->option('persona');
        $behaviorCount = (int) $this->option('behaviors');
        $email = $this->option('email') ?: 'demo-' . time() . '@example.com';

        if (! isset($this->personas[$persona])) {
            $this->error("Unknown persona: {$persona}");
            $this->line('Available: ' . implode(', ', array_keys($this->personas)));
            return self::FAILURE;
        }

        $personaData = $this->personas[$persona];

        $this->info("=== Creating Demo User ===");
        $this->info("Persona: {$persona} ({$personaData['label']})");
        $this->info("Email: {$email}");
        $this->info("Behaviors: {$behaviorCount}");
        $this->newLine();

        // Step 1: Find products in persona categories
        $categoryIds = $this->getCategoryIds($personaData['categories']);
        if (empty($categoryIds)) {
            $this->error('No seeded categories found. Run `make seed-store` first.');
            return self::FAILURE;
        }

        $products = DB::table('product_categories')
            ->join('products', 'products.id', '=', 'product_categories.product_id')
            ->whereIn('product_categories.category_id', $categoryIds)
            ->distinct()
            ->pluck('products.id')
            ->toArray();

        if (empty($products)) {
            $this->error('No products found in persona categories. Run `make seed-store` first.');
            return self::FAILURE;
        }

        $this->info("[1/3] Found " . count($products) . " products in {$personaData['label']} categories");

        // Step 2: Create or update customer
        $customerId = $this->ensureCustomer($email, $persona);
        $this->info("[2/3] Customer ready (ID: {$customerId})");

        // Step 3: Create behaviors — mostly views + some carts/purchases
        $this->info("[3/3] Creating {$behaviorCount} behaviors...");
        $this->createDemoBehaviors($customerId, $products, $behaviorCount);

        $this->newLine();
        $this->info('=== Demo User Ready ===');
        $this->newLine();

        $totalBehaviors = DB::table('user_behaviors')->where('customer_id', $customerId)->count();

        $this->table(['Field', 'Value'], [
            ['Email', $email],
            ['Password', 'password'],
            ['Customer ID', $customerId],
            ['Persona', "{$persona} ({$personaData['label']})"],
            ['Total behaviors', $totalBehaviors],
        ]);

        // Show behavior breakdown by parent category
        $this->newLine();
        $this->info('Behavior distribution by category:');
        $catBreakdown = DB::table('user_behaviors')
            ->join('product_categories', 'product_categories.product_id', '=', 'user_behaviors.product_id')
            ->join('category_translations', function ($join) {
                $join->on('category_translations.category_id', '=', 'product_categories.category_id')
                    ->where('category_translations.locale', '=', 'en');
            })
            ->join('categories', function ($join) {
                $join->on('categories.id', '=', 'product_categories.category_id')
                    ->whereNotNull('categories.parent_id');
            })
            ->where('user_behaviors.customer_id', $customerId)
            ->whereNotNull('user_behaviors.product_id')
            ->select('category_translations.name', DB::raw('COUNT(*) as cnt'))
            ->groupBy('category_translations.name')
            ->orderByDesc('cnt')
            ->limit(10)
            ->get();

        foreach ($catBreakdown as $row) {
            $bar = str_repeat('█', min($row->cnt, 40));
            $this->line("  {$row->name}: {$row->cnt} {$bar}");
        }

        $this->newLine();
        $this->info('Next steps:');
        $this->line("  1. Train model:  make train-recommendations");
        $this->line("  2. Get token:    curl -s -X POST http://localhost:8000/api/v1/auth/token -H 'Content-Type: application/json' -d '{\"email\":\"{$email}\",\"password\":\"password\"}'");
        $this->line("  3. Get recs:     curl -s http://localhost:8000/api/v1/recommendations -H 'Authorization: Bearer {token}' | python3 -m json.tool");
        $this->line("  4. Interact:     make demo-interact EMAIL={$email} CATEGORY=beauty COUNT=5");
        $this->line("  5. Retrain:      make train-recommendations");
        $this->line("  6. Compare recs: repeat step 3");

        return self::SUCCESS;
    }

    private function getCategoryIds(array $categoryNames): array
    {
        $slugs = array_map(fn ($name) => 'seed-' . \Illuminate\Support\Str::slug($name), $categoryNames);

        return DB::table('category_translations')
            ->whereIn('slug', $slugs)
            ->where('locale', 'en')
            ->pluck('category_id')
            ->toArray();
    }

    private function ensureCustomer(string $email, string $persona): int
    {
        $existing = DB::table('customers')->where('email', $email)->first();

        if ($existing) {
            // Clear old behaviors for clean demo
            DB::table('user_behaviors')->where('customer_id', $existing->id)->delete();
            $this->warn("  Existing user found — cleared old behaviors for clean demo");
            return $existing->id;
        }

        $now = Carbon::now();

        return DB::table('customers')->insertGetId([
            'first_name'        => 'Demo',
            'last_name'         => ucfirst(str_replace('_', ' ', $persona)),
            'gender'            => 'Male',
            'email'             => $email,
            'password'          => Hash::make('password'),
            'status'            => 1,
            'is_verified'       => 1,
            'customer_group_id' => 1,
            'channel_id'        => 1,
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);
    }

    private function createDemoBehaviors(int $customerId, array $productIds, int $count): void
    {
        $now = Carbon::now();
        $batch = [];

        // Use a diverse but focused set of products (pick up to 8 unique products)
        $focusProducts = collect($productIds)->shuffle()->take(min(8, count($productIds)))->values()->toArray();

        for ($i = 0; $i < $count; $i++) {
            // Pick from focus set — creates repeat views (realistic)
            $productId = $focusProducts[array_rand($focusProducts)];

            // Distribution: 60% view, 15% cart_add, 10% wishlist, 10% purchase, 5% cart_remove
            $rand = mt_rand(1, 100);
            $eventType = match (true) {
                $rand <= 60 => BehaviorEventType::ProductView,
                $rand <= 75 => BehaviorEventType::CartAdd,
                $rand <= 85 => BehaviorEventType::WishlistAdd,
                $rand <= 95 => BehaviorEventType::Purchase,
                default     => BehaviorEventType::CartRemove,
            };

            // Spread over last 7 days
            $hoursAgo = mt_rand(1, 168);
            $createdAt = $now->copy()->subHours($hoursAgo);

            $batch[] = [
                'customer_id' => $customerId,
                'product_id'  => $productId,
                'event_type'  => $eventType->value,
                'weight'      => $eventType->weight(),
                'metadata'    => json_encode(['source' => 'demo']),
                'channel_id'  => 1,
                'created_at'  => $createdAt,
                'updated_at'  => $createdAt,
            ];
        }

        DB::table('user_behaviors')->insert($batch);
    }
}
