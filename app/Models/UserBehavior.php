<?php

namespace App\Models;

use App\Enums\BehaviorEventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Customer\Models\Customer;
use Webkul\Product\Models\Product;

class UserBehavior extends Model
{
    protected $table = 'user_behaviors';

    protected $fillable = [
        'customer_id',
        'product_id',
        'event_type',
        'weight',
        'metadata',
        'channel_id',
    ];

    protected $casts = [
        'metadata' => 'array',
        'weight' => 'decimal:1',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * Create a behavior record from a typed event.
     */
    public static function record(
        int $customerId,
        BehaviorEventType $eventType,
        ?int $productId = null,
        ?array $metadata = null,
        ?int $channelId = null,
    ): self {
        return self::create([
            'customer_id' => $customerId,
            'product_id' => $productId,
            'event_type' => $eventType->value,
            'weight' => $eventType->weight(),
            'metadata' => $metadata,
            'channel_id' => $channelId,
        ]);
    }
}
