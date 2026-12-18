<?php

namespace App\Kafka;

use Illuminate\Support\Facades\Log;
use Junges\Kafka\Facades\Kafka;
use Junges\Kafka\Message\Message;
use Throwable;

/**
 * Singleton service for publishing events to Kafka.
 *
 * Usage:
 *
 *   // Via DI (recommended in services/listeners):
 *   app(KafkaProducer::class)->publish(new KafkaMessage(KafkaEvent::OrderPlaced, [...]));
 *
 *   // Shorthand:
 *   app(KafkaProducer::class)->event(KafkaEvent::OrderPlaced, $payload);
 *
 *   // Async via queue (recommended from controllers/listeners):
 *   PublishKafkaEvent::dispatch(KafkaEvent::OrderPlaced, $payload)->onQueue('kafka');
 */
class KafkaProducer
{
    /**
     * @throws Throwable
     */
    public function publish(KafkaMessage $message): void
    {
        $topic = $message->topic()->value;

        try {
            Kafka::publishOn($topic)
                ->withMessage(new Message(body: $message->toArray()))
                ->send();

            Log::debug("Kafka published [{$message->event->value}] → {$topic}");
        } catch (Throwable $e) {
            Log::error("Kafka publish failed [{$message->event->value}] → {$topic}: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * @throws Throwable
     */
    public function event(KafkaEvent $event, array $payload, string $version = '1.0'): void
    {
        $this->publish(new KafkaMessage($event, $payload, $version));
    }
}
