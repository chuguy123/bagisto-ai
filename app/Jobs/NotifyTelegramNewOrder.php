<?php

namespace App\Jobs;

use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Webkul\Sales\Models\Order;

class NotifyTelegramNewOrder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        public readonly int $orderId
    ) {}

    public function handle(TelegramService $telegram): void
    {
        if (! config('services.telegram.bot_token') || ! config('services.telegram.chat_id')) {
            return;
        }

        $order = Order::with('items')->find($this->orderId);

        if (! $order) {
            return;
        }

        $text = implode("\n", [
            "🛒 *New order #{$order->increment_id}*",
            "Customer: {$order->customer_full_name}",
            "Email: {$order->customer_email}",
            "Total: {$order->base_grand_total} {$order->order_currency_code}",
            "Items: {$order->items->count()}",
        ]);

        $telegram->sendMessage($text);
    }
}
