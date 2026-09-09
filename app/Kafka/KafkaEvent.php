<?php

namespace App\Kafka;

/**
 * All Kafka events in the system.
 *
 * Each event knows which topic it belongs to — so publishing requires
 * only the event + payload, the topic is resolved automatically.
 *
 * Naming convention: <entity>. <action> (e.g., order.placed)
 */
enum KafkaEvent: string
{
    // --- Orders ---
    case OrderPlaced = 'order.placed';
    case OrderCancelled = 'order.cancelled';
    case OrderShipped = 'order.shipped';
    case OrderRefunded = 'order.refunded';

    // --- Cart ---
    case CartAbandoned = 'cart.abandoned';
    case CartItemAdded = 'cart.item_added';
    case CartItemRemoved = 'cart.item_removed';

    // --- Products ---
    case ProductViewed = 'product.viewed';
    case ProductReviewed = 'product.reviewed';
    case ProductPurchased = 'product.purchased';
    case ProductWishlisted = 'product.wishlisted';
    case ProductUpdated = 'product.updated';

    // --- Users ---
    case UserRegistered = 'user.registered';
    case UserLoggedIn = 'user.logged_in';

    public function topic(): KafkaTopic
    {
        return match ($this) {
            self::OrderPlaced,
            self::OrderCancelled,
            self::OrderShipped,
            self::OrderRefunded => KafkaTopic::Orders,

            self::CartAbandoned,
            self::CartItemAdded,
            self::CartItemRemoved => KafkaTopic::Cart,

            self::ProductViewed,
            self::ProductReviewed,
            self::ProductPurchased,
            self::ProductWishlisted,
            self::ProductUpdated => KafkaTopic::Products,

            self::UserRegistered,
            self::UserLoggedIn => KafkaTopic::Users,
        };
    }
}
