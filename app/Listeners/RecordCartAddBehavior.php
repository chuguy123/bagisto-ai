<?php

namespace App\Listeners;

use App\Enums\BehaviorEventType;
use App\Jobs\PublishKafkaEvent;
use App\Kafka\KafkaEvent;
use App\Models\UserBehavior;
use Webkul\Checkout\Models\Cart;

class RecordCartAddBehavior
{
    public function handle(Cart $cart): void
    {
        if (! $cart->customer_id) {
            return;
        }

        // Get the most recently added item
        $latestItem = $cart->items()->latest('id')->first();

        if (! $latestItem) {
            return;
        }

        UserBehavior::record(
            customerId: $cart->customer_id,
            eventType: BehaviorEventType::CartAdd,
            productId: $latestItem->product_id,
            metadata: [
                'qty' => $latestItem->quantity,
                'price' => (float) $latestItem->base_price,
            ],
            channelId: $cart->channel_id,
        );

        PublishKafkaEvent::dispatch(KafkaEvent::CartItemAdded, [
            'customer_id' => $cart->customer_id,
            'product_id' => $latestItem->product_id,
            'qty' => $latestItem->quantity,
        ])->onQueue('kafka');
    }
}
