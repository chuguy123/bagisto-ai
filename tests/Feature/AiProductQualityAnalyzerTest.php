<?php

use App\Enums\AiRunStatus;
use App\Enums\AiStopReason;
use App\Models\AiProductInsight;
use App\Services\Ai\Analysis\ProductQualityAnalyzer;
use App\Services\Ai\FakeAiAnalyst;

beforeEach(function () {
    // These tests are about what the analyser does with a catalogue, so they must
    // not inherit insights left by a real run in the dev database — a cached row
    // would silently turn "analysed 3 products" into "reused 3, called nobody".
    // Inside DatabaseTransactions this is rolled back with everything else.
    AiProductInsight::query()->delete();

    config([
        'ai.pricing' => ['fake-model' => ['input' => 1.00, 'output' => 10.00]],
        'ai.model' => 'fake-model',
    ]);
});

function gradingAnalyst(float $costUsd = 0.001): FakeAiAnalyst
{
    return FakeAiAnalyst::returning([
        'informativeness' => 2,
        'completeness' => 1,
        'clarity' => 3,
        'issues' => ['No dimensions given'],
        'suggestion' => 'Add materials and dimensions.',
    ], costUsd: $costUsd);
}

it('grades a slice of the catalogue and records the spend', function () {
    $analyst = gradingAnalyst();

    $run = (new ProductQualityAnalyzer($analyst))->run(['limit' => 3], budgetUsd: 1.0);

    expect($run->status)->toBe(AiRunStatus::Done)
        ->and($run->items_total)->toBe(3)
        ->and($run->items_processed)->toBe(3)
        ->and($run->itemsSkipped())->toBe(0)
        ->and((float) $run->cost_usd)->toBe(0.003)
        ->and($run->insights)->toHaveCount(3);
});

it('returns one row per product even when it sits in several categories', function () {
    // The seeder files every product under both a leaf and its parent category.
    // A join without aggregation returns it once per category, and the second
    // pass hits the cache the first one just wrote — inflating items_total and
    // reporting invented cache reuse.
    $analyst = gradingAnalyst();

    $run = (new ProductQualityAnalyzer($analyst))->run(['limit' => 5], budgetUsd: 1.0);

    expect($run->items_from_cache)->toBe(0)
        ->and($run->insights->pluck('product_id')->unique())->toHaveCount($run->items_processed);
});

it('does not pay twice for copy that has not changed', function () {
    $first = gradingAnalyst();
    (new ProductQualityAnalyzer($first))->run(['limit' => 3], budgetUsd: 1.0);

    $second = gradingAnalyst();
    $run = (new ProductQualityAnalyzer($second))->run(['limit' => 3], budgetUsd: 1.0);

    expect($run->items_from_cache)->toBe(3)
        ->and($run->items_processed)->toBe(0)
        ->and((float) $run->cost_usd)->toBe(0.0)
        ->and($second->requests)->toBeEmpty();
});

it('stops on budget and says how much it never looked at', function () {
    // Two products' worth of budget, five in scope.
    $analyst = gradingAnalyst(costUsd: 0.001);

    $run = (new ProductQualityAnalyzer($analyst))->run(['limit' => 5], budgetUsd: 0.002);

    expect($run->stop_reason)->toBe(AiStopReason::BudgetExhausted)
        ->and($run->items_processed)->toBe(2)
        ->and($run->itemsSkipped())->toBe(3)
        ->and($analyst->requests)->toHaveCount(2);
});

it('merges our duplication finding into the stored scores', function () {
    // The model is never asked about uniqueness, so the score can only come
    // from CopyDuplication.
    $analyst = gradingAnalyst();

    $run = (new ProductQualityAnalyzer($analyst))->run(['limit' => 1], budgetUsd: 1.0);
    $insight = $run->insights->first();

    expect($insight->scores)->toHaveKeys([
        'informativeness', 'completeness', 'clarity', 'uniqueness', 'shared_copy_ratio',
    ])->and($insight->scores['uniqueness'])->toBeInt();
});

it('never asks the model to judge uniqueness', function () {
    $analyst = gradingAnalyst();
    (new ProductQualityAnalyzer($analyst))->run(['limit' => 1], budgetUsd: 1.0);

    expect(strtolower($analyst->requests[0]->systemPrompt))->not->toContain('unique');
});

it('stores what the model said about the copy', function () {
    $analyst = gradingAnalyst();
    $run = (new ProductQualityAnalyzer($analyst))->run(['limit' => 1], budgetUsd: 1.0);

    $insight = AiProductInsight::where('run_id', $run->id)->first();

    expect($insight->issues)->toContain('No dimensions given')
        ->and($insight->suggestion)->toBe('Add materials and dimensions.')
        ->and($insight->model)->toBe('fake-model');
});
