<?php

namespace App\Listeners;

use App\Enums\BehaviorEventType;
use App\Jobs\PublishKafkaEvent;
use App\Kafka\KafkaEvent;
use App\Models\UserBehavior;
use Webkul\Customer\Models\Wishlist;

class RecordWishlistBehavior
{
    public function handle(Wishlist $wishlist): void
    {
        if (! $wishlist->customer_id) {
            return;
        }

        UserBehavior::record(
            customerId: $wishlist->customer_id,
            eventType: BehaviorEventType::WishlistAdd,
            productId: $wishlist->product_id,
            channelId: $wishlist->channel_id,
        );

        PublishKafkaEvent::dispatch(KafkaEvent::ProductWishlisted, [
            'customer_id' => $wishlist->customer_id,
            'product_id' => $wishlist->product_id,
        ])->onQueue('kafka');
    }
}
