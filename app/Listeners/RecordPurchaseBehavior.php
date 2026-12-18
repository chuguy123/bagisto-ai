<?php

namespace App\Listeners;

use App\Enums\BehaviorEventType;
use App\Jobs\PublishKafkaEvent;
use App\Kafka\KafkaEvent;
use App\Models\UserBehavior;
use Webkul\Sales\Models\Order;

class RecordPurchaseBehavior
{
    public function handle(Order $order): void
    {
        if (! $order->customer_id) {
            return;
        }

        foreach ($order->items as $item) {
            UserBehavior::record(
                customerId: $order->customer_id,
                eventType: BehaviorEventType::Purchase,
                productId: $item->product_id,
                metadata: [
                    'order_id' => $order->id,
                    'qty' => $item->qty_ordered,
                    'price' => (float) $item->base_price,
                ],
                channelId: $order->channel_id,
            );

            PublishKafkaEvent::dispatch(KafkaEvent::ProductPurchased, [
                'customer_id' => $order->customer_id,
                'product_id' => $item->product_id,
                'qty' => $item->qty_ordered,
                'price' => (float) $item->base_price,
                'order_id' => $order->id,
            ])->onQueue('kafka');
        }
    }
}
