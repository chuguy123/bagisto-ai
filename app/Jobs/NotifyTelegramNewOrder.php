<?php

namespace App\Jobs;

use App\Services\Contracts\TelegramServiceInterface;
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

    public function handle(TelegramServiceInterface $telegram): void
    {
        $order = Order::with('items')->find($this->orderId);

        if (! $order) {
            return;
        }

        $telegram->send($this->formatMessage($order));
    }

    private function formatMessage(Order $order): string
    {
        $items = $order->items
            ->map(fn ($i) => "  • {$i->name} x{$i->qty_ordered} — {$i->base_price} {$order->order_currency_code}")
            ->join("\n");

        return implode("\n", [
            "🛒 <b>New order #{$order->increment_id}</b>",
            '',
            "<b>Customer:</b> {$order->customer_full_name}",
            "<b>Email:</b> {$order->customer_email}",
            "<b>Total:</b> $order->base_grand_total $order->order_currency_code",
            '',
            '<b>Items:</b>',
            $items,
        ]);
    }
}
