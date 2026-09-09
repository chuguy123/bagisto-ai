<?php

use App\Enums\AiAnalysisType;
use App\Jobs\AnalyzeProductCopy;
use App\Jobs\PublishKafkaEvent;
use App\Kafka\Consumers\ProductCopyConsumer;
use App\Kafka\KafkaEvent;
use App\Kafka\KafkaTopic;
use App\Listeners\PublishProductUpdated;
use App\Models\AiAnalysisRun;
use App\Models\AiProductInsight;
use App\Services\Ai\FakeAiAnalyst;
use App\Services\Contracts\AiAnalystInterface;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

it('routes the new event to the products topic', function () {
    expect(KafkaEvent::ProductUpdated->topic())->toBe(KafkaTopic::Products);
});

it('publishes a kafka event when a product is edited', function () {
    Bus::fake();

    (new PublishProductUpdated())->handle((object) ['id' => 42]);

    Bus::assertDispatched(
        PublishKafkaEvent::class,
        fn (PublishKafkaEvent $job) => $job->event === KafkaEvent::ProductUpdated
            && $job->payload === ['product_id' => 42]
    );
});

it('ignores an edit event with no product behind it', function () {
    Bus::fake();

    (new PublishProductUpdated())->handle(null);

    Bus::assertNothingDispatched();
});

it('queues an analysis job when it consumes a product update', function () {
    Queue::fake();

    $consumer = new ProductCopyConsumer();
    $handle = (new ReflectionClass($consumer))->getMethod('handle');
    $handle->setAccessible(true);
    $handle->invoke($consumer, KafkaEvent::ProductUpdated, ['product_id' => 7], []);

    Queue::assertPushed(AnalyzeProductCopy::class, fn ($job) => $job->productId === 7);
});

it('ignores product events that are not edits', function () {
    // The topic carries views, purchases and wishlist adds too; re-grading copy
    // on every product view would be a bill, not a feature.
    Queue::fake();

    $consumer = new ProductCopyConsumer();
    $handle = (new ReflectionClass($consumer))->getMethod('handle');
    $handle->setAccessible(true);
    $handle->invoke($consumer, KafkaEvent::ProductViewed, ['product_id' => 7], []);

    Queue::assertNothingPushed();
});

it('puts the analysis job on the rate-limited ai queue', function () {
    expect((new AnalyzeProductCopy(1))->queue)->toBe('ai');
});

it('backs off further each time rather than hammering a rate limit', function () {
    expect((new AnalyzeProductCopy(1))->backoff)->toBe([10, 60, 180]);
});

it('grades just the one product the job names', function () {
    AiProductInsight::query()->delete();
    config(['ai.pricing' => ['fake-model' => ['input' => 1.0, 'output' => 10.0]], 'ai.model' => 'fake-model']);

    $productId = (int) DB::table('product_flat')->where('status', 1)->value('product_id');

    app()->instance(AiAnalystInterface::class, FakeAiAnalyst::returning([
        'informativeness' => 3, 'completeness' => 3, 'clarity' => 3,
        'issues' => [], 'suggestion' => 'Fine.',
    ], costUsd: 0.001));

    (new AnalyzeProductCopy($productId))->handle(app(AiAnalystInterface::class));

    $run = AiAnalysisRun::where('type', AiAnalysisType::ProductQuality)->latest('id')->first();

    expect($run->items_total)->toBe(1)
        ->and($run->items_processed)->toBe(1)
        ->and(AiProductInsight::where('product_id', $productId)->count())->toBe(1);
});
