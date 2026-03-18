<?php

namespace App\Kafka\Consumers;

use App\Kafka\KafkaEvent;
use App\Kafka\KafkaTopic;
use Carbon\Exceptions\Exception;
use Illuminate\Support\Facades\Log;
use Junges\Kafka\Contracts\KafkaConsumerMessage;
use Junges\Kafka\Exceptions\KafkaConsumerException;
use Junges\Kafka\Facades\Kafka;
use Throwable;

/**
 * Abstract base for all Kafka consumers.
 *
 * To create a consumer, extend this class and implement:
 *  - topics() — which topics to subscribe to
 *  - handle() — what to do with each message
 *
 * Example:
 *
 *   class OrderAnalyticsConsumer extends BaseConsumer
 *   {
 *       protected function topics(): array
 *       {
 *           return [KafkaTopic::Orders];
 *       }
 *
 *       protected function handle(KafkaEvent $event, array $payload, array $meta): void
 *       {
 *           match ($event) {
 *               KafkaEvent::OrderPlaced => $this->onOrderPlaced($payload),
 *               default => null,
 *           };
 *       }
 *   }
 *
 * Run via artisan command:
 *   php artisan kafka:consume orders-analytics
 */
abstract class BaseConsumer
{
    /** @return KafkaTopic[] */
    abstract protected function topics(): array;

    abstract protected function handle(KafkaEvent $event, array $payload, array $meta): void;

    protected function groupId(): string
    {
        return config('kafka.consumer_group_id', 'bagisto');
    }

    /**
     * @throws Exception
     * @throws KafkaConsumerException
     */
    public function run(): void
    {
        $topics = array_map(fn (KafkaTopic $t) => $t->value, $this->topics());

        Log::info(static::class.' starting, topics: '.implode(', ', $topics));

        Kafka::createConsumer($topics)
            ->withConsumerGroupId($this->groupId())
            ->withHandler(function (KafkaConsumerMessage $message) {
                $this->dispatch($message);
            })
            ->build()
            ->consume();
    }

    /**
     * @throws Throwable
     */
    private function dispatch(KafkaConsumerMessage $message): void
    {
        $body = $message->getBody();

        $eventValue = $body['event'] ?? null;
        $payload = $body['payload'] ?? [];
        $meta = $body['meta'] ?? [];

        if ($eventValue === null) {
            Log::warning(static::class.': received message without event field', ['body' => $body]);

            return;
        }

        $event = KafkaEvent::tryFrom($eventValue);

        if ($event === null) {
            Log::warning(static::class.": unknown event [{$eventValue}], skipping");

            return;
        }

        try {
            $this->handle($event, $payload, $meta);
        } catch (Throwable $e) {
            Log::error(static::class.": failed to handle [{$eventValue}]: {$e->getMessage()}");
            throw $e;
        }
    }
}
