<?php

namespace App\Listeners;

use App\Jobs\PublishKafkaEvent;
use App\Kafka\KafkaEvent;

/**
 * Announces a product edit so the copy analysis can catch up with it.
 */
class PublishProductUpdated
{
    public function handle(mixed $product): void
    {
        $id = is_object($product) ? ($product->id ?? null) : null;

        if (! $id) {
            return;
        }

        PublishKafkaEvent::dispatch(KafkaEvent::ProductUpdated, ['product_id' => (int) $id]);
    }
}
