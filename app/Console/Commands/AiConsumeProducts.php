<?php

namespace App\Console\Commands;

use App\Kafka\Consumers\ProductCopyConsumer;
use Illuminate\Console\Command;

class AiConsumeProducts extends Command
{
    protected $signature = 'ai:consume-products';

    protected $description = 'Consume product events and queue copy re-analysis';

    public function handle(ProductCopyConsumer $consumer): int
    {
        $this->info('Consuming product events — Ctrl+C to stop.');

        $consumer->run();

        return self::SUCCESS;
    }
}
