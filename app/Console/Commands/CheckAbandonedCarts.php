<?php

namespace App\Console\Commands;

use App\Jobs\PublishKafkaEvent;
use App\Jobs\SendAbandonedCartReminder;
use App\Kafka\KafkaEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Webkul\Checkout\Models\Cart;

class CheckAbandonedCarts extends Command
{
    protected $signature = 'carts:check-abandoned
                            {--hours=2 : Hours of inactivity before cart is considered abandoned}';

    protected $description = 'Find abandoned carts and dispatch reminder notifications';

    public function handle(): void
    {
        $hours = (int) $this->option('hours');

        $carts = Cart::query()
            ->whereNotNull('customer_id')
            ->where('is_active', true)
            ->where('updated_at', '<=', now()->subHours($hours))
            ->where('updated_at', '>=', now()->subHours($hours + 24))
            ->with('customer')
            ->get();

        if ($carts->isEmpty()) {
            $this->info('No abandoned carts found.');

            return;
        }

        $dispatched = 0;

        foreach ($carts as $cart) {
            $cacheKey = "cart_reminder_sent:{$cart->id}";

            // Skip carts that already received a reminder in the last 48 hours
            if (Cache::has($cacheKey)) {
                continue;
            }

            SendAbandonedCartReminder::dispatch($cart->id)
                ->onQueue('notifications');

            PublishKafkaEvent::dispatch(KafkaEvent::CartAbandoned, [
                'cart_id' => $cart->id,
                'customer_id' => $cart->customer_id,
                'updated_at' => $cart->updated_at->toIso8601String(),
            ])->onQueue('kafka');

            Cache::put($cacheKey, true, now()->addHours(48));

            $dispatched++;
        }

        $skipped = $carts->count() - $dispatched;
        $this->info("Dispatched reminders for {$dispatched} abandoned cart(s). Skipped (already notified): {$skipped}.");
    }
}
