<?php

namespace App\Listeners;

use App\Enums\BehaviorEventType;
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
        }
    }
}
