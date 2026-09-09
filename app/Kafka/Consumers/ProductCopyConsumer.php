<?php

namespace App\Kafka\Consumers;

use App\Jobs\AnalyzeProductCopy;
use App\Kafka\KafkaEvent;
use App\Kafka\KafkaTopic;
use Illuminate\Support\Facades\Log;

/**
 * Listens for product changes and queues a re-grade of the copy.
 *
 * The consumer only enqueues; the API call happens on the `ai` queue. Calling
 * the provider inline would block message consumption for the length of a
 * network round trip and put the consumer's lag at the mercy of rate limits.
 */
class ProductCopyConsumer extends BaseConsumer
{
    /** @return KafkaTopic[] */
    protected function topics(): array
    {
        return [KafkaTopic::Products];
    }

    protected function groupId(): string
    {
        return 'ai-product-copy';
    }

    protected function handle(KafkaEvent $event, array $payload, array $meta): void
    {
        if ($event !== KafkaEvent::ProductUpdated) {
            return;
        }

        $productId = $payload['product_id'] ?? null;

        if (! is_numeric($productId)) {
            Log::warning('ProductCopyConsumer: product.updated without a product_id', $payload);

            return;
        }

        // Not analysed here and now: the job checks the content hash, so an edit
        // that did not touch the copy costs nothing.
        AnalyzeProductCopy::dispatch((int) $productId);
    }
}
