<?php

use App\Enums\AiAnalysisType;
use App\Enums\AiRunStatus;
use App\Services\Ai\Analysis\PriceAnomalyAnalyzer;

it('computes quartiles by interpolation', function () {
    $stats = (new PriceAnomalyAnalyzer())->quartiles([1, 2, 3, 4, 5, 6, 7, 8, 9]);

    expect($stats['median'])->toBe(5.0)
        ->and($stats['q1'])->toBe(3.0)
        ->and($stats['q3'])->toBe(7.0);
});

it('places the fences one and a half IQRs beyond the quartiles', function () {
    $stats = (new PriceAnomalyAnalyzer())->quartiles([10, 20, 30, 40, 50]);

    // q1 = 20, q3 = 40, iqr = 20 -> fences at -10 and 70
    expect($stats['lower_fence'])->toBe(-10.0)
        ->and($stats['upper_fence'])->toBe(70.0);
});

it('is not dragged around by the outlier it is meant to find', function () {
    // The point of quartiles over mean/stddev: one absurd price must not widen
    // the range until it looks normal.
    $withOutlier = (new PriceAnomalyAnalyzer())->quartiles([10, 11, 12, 13, 14, 15, 16, 9999]);
    $without = (new PriceAnomalyAnalyzer())->quartiles([10, 11, 12, 13, 14, 15, 16]);

    expect(abs($withOutlier['median'] - $without['median']))->toBeLessThan(2.0);
});

it('handles a single price without dividing by zero', function () {
    $stats = (new PriceAnomalyAnalyzer())->quartiles([42.0]);

    expect($stats['median'])->toBe(42.0)
        ->and($stats['lower_fence'])->toBe(42.0)
        ->and($stats['upper_fence'])->toBe(42.0);
});

it('produces a free run with a report attached', function () {
    $run = (new PriceAnomalyAnalyzer())->run();

    expect($run->status)->toBe(AiRunStatus::Done)
        ->and($run->type)->toBe(AiAnalysisType::PriceAnomaly)
        ->and($run->type->usesModel())->toBeFalse()
        ->and((float) $run->cost_usd)->toBe(0.0)
        ->and($run->prompt_tokens)->toBe(0)
        ->and($run->reports)->toHaveCount(1);
});

it('counts distinct products, not product-category pairs', function () {
    // Every product sits in a leaf category and its parent, so the pair count is
    // about double. Reporting pairs as products would claim a catalogue twice
    // the real size.
    $run = (new PriceAnomalyAnalyzer())->run();
    $data = $run->reports->first()->data;

    expect($data['products'])->toBeLessThanOrEqual($data['comparisons'])
        ->and($run->items_processed)->toBe($data['products']);
});

it('names the categories it could not assess instead of staying silent', function () {
    // Saying nothing about a category too small to judge reads as "nothing wrong
    // there", which is a different claim entirely.
    $run = (new PriceAnomalyAnalyzer())->run();
    $report = $run->reports->first();

    expect($report->data)->toHaveKey('skipped_categories');

    if ($report->data['skipped_categories'] !== []) {
        expect($report->body_markdown)->toContain('Not assessed');
    }
});

it('warns that unusual is not the same as wrong', function () {
    $run = (new PriceAnomalyAnalyzer())->run();

    expect($run->reports->first()->body_markdown)->toContain('not that it is wrong');
});
