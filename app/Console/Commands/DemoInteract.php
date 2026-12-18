<?php

namespace App\Console\Commands;

use App\Enums\BehaviorEventType;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoInteract extends Command
{
    protected $signature = 'app:demo-interact
        {--email=demo@example.com : Customer email}
        {--category= : Parent category slug: electronics, clothing, home, sports, books, beauty}
        {--count=5 : Number of interactions to add}';

    protected $description = 'Add demo interactions for a user in a new category (to show recommendation shift)';

    /**
     * Shorthand aliases → actual parent category names used in seeder.
     */
    private array $categoryAliases = [
        'electronics' => 'Electronics',
        'clothing'    => 'Clothing',
        'home'        => 'Home & Kitchen',
        'sports'      => 'Sports & Outdoors',
        'books'       => 'Books & Media',
        'beauty'      => 'Beauty & Health',
    ];

    public function handle(): int
    {
        $email = $this->option('email');
        $categoryAlias = $this->option('category');
        $count = (int) $this->option('count');

        if (! $categoryAlias) {
            $this->error('--category is required');
            $this->line('Available: ' . implode(', ', array_keys($this->categoryAliases)));
            return self::FAILURE;
        }

        $parentCategoryName = $this->categoryAliases[$categoryAlias] ?? null;
        if (! $parentCategoryName) {
            $this->error("Unknown category alias: {$categoryAlias}");
            $this->line('Available: ' . implode(', ', array_keys($this->categoryAliases)));
            return self::FAILURE;
        }

        // Find customer
        $customer = DB::table('customers')->where('email', $email)->first();
        if (! $customer) {
            $this->error("Customer not found: {$email}");
            $this->line('Create one first: make demo-user');
            return self::FAILURE;
        }

        // Find parent category and its children
        $parentSlug = 'seed-' . Str::slug($parentCategoryName);
        $parentCatId = DB::table('category_translations')
            ->where('slug', $parentSlug)
            ->where('locale', 'en')
            ->value('category_id');

        if (! $parentCatId) {
            $this->error("Category not found: {$parentCategoryName}. Run `make seed-store` first.");
            return self::FAILURE;
        }

        // Get all child category IDs
        $childCatIds = DB::table('categories')
            ->where('parent_id', $parentCatId)
            ->pluck('id')
            ->toArray();

        $allCatIds = array_merge([$parentCatId], $childCatIds);

        // Find products in these categories
        $products = DB::table('product_categories')
            ->whereIn('category_id', $allCatIds)
            ->distinct()
            ->pluck('product_id')
            ->toArray();

        if (empty($products)) {
            $this->error("No products found in {$parentCategoryName}");
            return self::FAILURE;
        }

        $this->info("Adding {$count} interactions in \"{$parentCategoryName}\" for {$email}");
        $this->info("Available products in category: " . count($products));
        $this->newLine();

        // Pick diverse products
        $focusProducts = collect($products)->shuffle()->take(min($count, count($products)))->values()->toArray();

        $now = Carbon::now();
        $batch = [];

        // Use strong signals: views + cart adds + purchases (to shift recommendations faster)
        for ($i = 0; $i < $count; $i++) {
            $productId = $focusProducts[$i % count($focusProducts)];

            // Heavy signals: 40% purchase, 30% cart_add, 20% wishlist, 10% view
            $rand = mt_rand(1, 100);
            $eventType = match (true) {
                $rand <= 40 => BehaviorEventType::Purchase,
                $rand <= 70 => BehaviorEventType::CartAdd,
                $rand <= 90 => BehaviorEventType::WishlistAdd,
                default     => BehaviorEventType::ProductView,
            };

            // Recent interactions (last few minutes — feels "live")
            $minutesAgo = $i * 2;

            $batch[] = [
                'customer_id' => $customer->id,
                'product_id'  => $productId,
                'event_type'  => $eventType->value,
                'weight'      => $eventType->weight(),
                'metadata'    => json_encode(['source' => 'demo_interact']),
                'channel_id'  => 1,
                'created_at'  => $now->copy()->subMinutes($minutesAgo),
                'updated_at'  => $now->copy()->subMinutes($minutesAgo),
            ];

            // Get product name for display
            $productName = DB::table('product_flat')
                ->where('product_id', $productId)
                ->where('locale', 'en')
                ->value('name') ?? "Product #{$productId}";

            $this->line("  {$eventType->value} (weight: {$eventType->weight()}) → {$productName}");
        }

        DB::table('user_behaviors')->insert($batch);

        $this->newLine();
        $totalBehaviors = DB::table('user_behaviors')->where('customer_id', $customer->id)->count();
        $this->info("Done! Total behaviors for user: {$totalBehaviors}");

        $this->newLine();
        $this->info('Next: retrain and check recommendations');
        $this->line('  1. make train-recommendations');
        $this->line('  2. curl with same token to see shifted recommendations');

        return self::SUCCESS;
    }
}
