<?php

namespace App\Listeners;

use App\Jobs\NotifyTelegramNewOrder;
use App\Jobs\PublishKafkaEvent;
use App\Jobs\SendOrderConfirmationEmail;
use App\Kafka\KafkaEvent;
use Webkul\Sales\Models\Order;

class OrderPlacedListener
{
    public function handle(Order $order): void
    {
        // Email confirmation to customer
        SendOrderConfirmationEmail::dispatch($order->id)
            ->onQueue('notifications');

        // Telegram alert to a store owner
        NotifyTelegramNewOrder::dispatch($order->id)
            ->onQueue('notifications');

        // Stream order event to Kafka for downstream AI services
        PublishKafkaEvent::dispatch(KafkaEvent::OrderPlaced, [
            'order_id' => $order->id,
            'customer_id' => $order->customer_id,
            'total' => $order->base_grand_total,
            'currency' => $order->order_currency_code,
            'items' => $order->items->map(fn ($i) => [
                'product_id' => $i->product_id,
                'qty' => $i->qty_ordered,
                'price' => $i->base_price,
            ])->toArray(),
            'created_at' => $order->created_at->toIso8601String(),
        ])->onQueue('kafka');
    }
}
