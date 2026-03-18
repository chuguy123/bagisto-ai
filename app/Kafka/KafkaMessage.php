<?php

namespace App\Kafka;

/**
 * Standard message envelope for all Kafka events.
 *
 * Every message published to Kafka has the same structure:
 *
 *   {
 *     "event":   "order.placed",
 *     "payload": { ... business data ... },
 *     "meta": {
 *       "source":    "bagisto",
 *       "version":   "1.0",
 *       "timestamp": "2026-03-19T00:00:00+00:00"
 *     }
 *   }
 *
 * This allows consumers (Python microservices) to:
 *  - identify the event type without inspecting the payload
 *  - version the schema and handle breaking changes gracefully
 *  - know the source service
 */
final readonly class KafkaMessage
{
    public function __construct(
        public KafkaEvent $event,
        public array $payload,
        public string $version = '1.0',
    ) {}

    public function topic(): KafkaTopic
    {
        return $this->event->topic();
    }

    public function toArray(): array
    {
        return [
            'event' => $this->event->value,
            'payload' => $this->payload,
            'meta' => [
                'source' => 'bagisto',
                'version' => $this->version,
                'timestamp' => now()->toIso8601String(),
            ],
        ];
    }
}
