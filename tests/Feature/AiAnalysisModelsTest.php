<?php

use App\Enums\AiAnalysisType;
use App\Enums\AiRunStatus;
use App\Enums\AiStopReason;
use App\Models\AiAnalysisRun;
use App\Models\AiProductInsight;
use App\Models\AiReport;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function anyProductId(): int
{
    $id = DB::table('products')->value('id');

    if (! $id) {
        test()->markTestSkipped('No products in test database.');
    }

    return (int) $id;
}

it('accumulates token usage and cost across calls', function () {
    $run = AiAnalysisRun::start(AiAnalysisType::ProductQuality, itemsTotal: 3);

    $run->recordUsage(100, 50, 0.0012);
    $run->recordUsage(200, 60, 0.0023);

    $run->refresh();

    expect($run->prompt_tokens)->toBe(300)
        ->and($run->completion_tokens)->toBe(110)
        ->and((float) $run->cost_usd)->toBe(0.0035);
});

it('reports the budget as exhausted only once spending reaches it', function () {
    $run = AiAnalysisRun::factory()->running()->withBudget(0.01)->create();

    expect($run->budgetExhausted())->toBeFalse();

    $run->recordUsage(1000, 500, 0.01);
    $run->refresh();

    expect($run->budgetExhausted())->toBeTrue();
});

it('treats a run without a budget as unbounded', function () {
    $run = AiAnalysisRun::factory()->running()->create(['budget_usd' => null]);

    $run->recordUsage(1_000_000, 1_000_000, 99.0);
    $run->refresh();

    expect($run->budgetExhausted())->toBeFalse();
});

it('counts what a partial run never got to', function () {
    // A run that stops on budget must be able to say so: 10 asked for, 4 fresh,
    // 2 reused, 4 untouched. Reporting this as a whole-catalogue verdict is the
    // failure mode these columns exist to prevent.
    $run = AiAnalysisRun::factory()->create([
        'items_total' => 10,
        'items_processed' => 4,
        'items_from_cache' => 2,
    ]);

    expect($run->itemsSkipped())->toBe(4);

    $run->finish(AiStopReason::BudgetExhausted);
    $run->refresh();

    expect($run->status)->toBe(AiRunStatus::Done)
        ->and($run->stop_reason)->toBe(AiStopReason::BudgetExhausted)
        ->and($run->finished_at)->not->toBeNull();
});

it('records the error when a run fails', function () {
    $run = AiAnalysisRun::factory()->running()->create();

    $run->fail('rate limited');
    $run->refresh();

    expect($run->status)->toBe(AiRunStatus::Failed)
        ->and($run->stop_reason)->toBe(AiStopReason::Error)
        ->and($run->error)->toBe('rate limited');
});

it('hashes product copy stably and notices any change', function () {
    $base = AiProductInsight::hashContent('Chair', 'Comfy', 'A very comfy chair.');

    expect(AiProductInsight::hashContent('Chair', 'Comfy', 'A very comfy chair.'))->toBe($base)
        ->and(AiProductInsight::hashContent('Chair', 'Comfy', 'A very comfy chair!'))->not->toBe($base)
        ->and(AiProductInsight::hashContent('Stool', 'Comfy', 'A very comfy chair.'))->not->toBe($base);
});

it('treats a null description the same as an empty one', function () {
    // Going from NULL to '' is not a change the model would see, so it must not
    // invalidate the cache and trigger a paid re-analysis.
    expect(AiProductInsight::hashContent('Chair', null, null))
        ->toBe(AiProductInsight::hashContent('Chair', '', ''));
});

it('refuses to store a second analysis of identical copy', function () {
    $productId = anyProductId();
    $hash = AiProductInsight::hashContent('Chair', 'Comfy', 'A very comfy chair.');

    AiProductInsight::factory()->create(['product_id' => $productId, 'content_hash' => $hash]);

    expect(fn () => AiProductInsight::factory()->create([
        'product_id' => $productId,
        'content_hash' => $hash,
    ]))->toThrow(QueryException::class);
});

it('finds a previous analysis of unchanged copy', function () {
    $productId = anyProductId();
    $hash = AiProductInsight::hashContent('Chair', 'Comfy', 'A very comfy chair.');

    $stored = AiProductInsight::factory()->create([
        'product_id' => $productId,
        'content_hash' => $hash,
    ]);

    expect(AiProductInsight::cachedFor($productId, $hash)?->id)->toBe($stored->id)
        ->and(AiProductInsight::cachedFor($productId, str_repeat('0', 64)))->toBeNull();
});

it('drops insights and reports along with their run', function () {
    $run = AiAnalysisRun::factory()->create();
    AiProductInsight::factory()->create(['run_id' => $run->id, 'product_id' => anyProductId()]);
    AiReport::factory()->create(['run_id' => $run->id]);

    $run->delete();

    expect(AiProductInsight::where('run_id', $run->id)->count())->toBe(0)
        ->and(AiReport::where('run_id', $run->id)->count())->toBe(0);
});

it('casts enums and json round-trip', function () {
    $run = AiAnalysisRun::factory()->create([
        'type' => AiAnalysisType::PriceAnomaly,
        'scope' => ['category_id' => 7],
    ]);

    $fresh = AiAnalysisRun::find($run->id);

    expect($fresh->type)->toBe(AiAnalysisType::PriceAnomaly)
        ->and($fresh->type->usesModel())->toBeFalse()
        ->and($fresh->scope)->toBe(['category_id' => 7]);
});
