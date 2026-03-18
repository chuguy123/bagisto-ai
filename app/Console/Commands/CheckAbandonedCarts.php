<?php

namespace App\Console\Commands;

use App\Jobs\PublishKafkaEvent;
use App\Jobs\SendAbandonedCartReminder;
use Illuminate\Console\Command;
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
            ->whereNull('is_gift')
            ->where('updated_at', '<=', now()->subHours($hours))
            ->where('updated_at', '>=', now()->subHours($hours + 24))
            ->with('customer')
            ->get();

        if ($carts->isEmpty()) {
            $this->info('No abandoned carts found.');

            return;
        }

        foreach ($carts as $cart) {
            SendAbandonedCartReminder::dispatch($cart->id)
                ->onQueue('notifications');

            PublishKafkaEvent::dispatch('carts.abandoned', [
                'cart_id'     => $cart->id,
                'customer_id' => $cart->customer_id,
                'updated_at'  => $cart->updated_at->toIso8601String(),
            ])->onQueue('kafka');
        }

        $this->info("Dispatched reminders for {$carts->count()} abandoned cart(s).");
    }
}
