<?php

namespace App\Enums;

enum BehaviorEventType: string
{
    case ProductView = 'product_view';
    case CartAdd = 'cart_add';
    case CartRemove = 'cart_remove';
    case WishlistAdd = 'wishlist_add';
    case Purchase = 'purchase';
    case Search = 'search';

    public function weight(): float
    {
        return match ($this) {
            self::ProductView => 1.0,
            self::CartAdd => 3.0,
            self::CartRemove => -1.0,
            self::WishlistAdd => 2.0,
            self::Purchase => 5.0,
            self::Search => 0.5,
        };
    }
}
