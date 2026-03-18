<?php

namespace App\Jobs;

use App\Kafka\KafkaEvent;
use App\Kafka\KafkaMessage;
use App\Kafka\KafkaProducer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class PublishKafkaEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 10;

    public function __construct(
        public readonly KafkaEvent $event,
        public readonly array $payload,
        public readonly string $version = '1.0',
    ) {}

    /**
     * @throws Throwable
     */
    public function handle(KafkaProducer $producer): void
    {
        $producer->publish(new KafkaMessage($this->event, $this->payload, $this->version));
    }
}
