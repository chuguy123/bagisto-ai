<?php

use App\Enums\AiAnalysisType;
use App\Enums\AiRunStatus;
use App\Services\Ai\Analysis\SalesTrendAnalyzer;
use Illuminate\Support\Facades\DB;

it('produces a free run with a report attached', function () {
    $run = (new SalesTrendAnalyzer())->run();

    expect($run->status)->toBe(AiRunStatus::Done)
        ->and($run->type)->toBe(AiAnalysisType::SalesTrends)
        ->and($run->type->usesModel())->toBeFalse()
        ->and((float) $run->cost_usd)->toBe(0.0)
        ->and($run->reports)->toHaveCount(1);
});

it('uses orders for sales figures when the store has enough of them', function () {
    $run = (new SalesTrendAnalyzer())->run();
    $report = $run->reports->first();

    expect($report->data['source'])->toBe('orders')
        ->and($report->body_markdown)->toContain('Sales figures come from orders');
});

it('falls back to behaviour events when there are too few orders, and says so', function () {
    // The report must never claim a source it did not use — the two phrasings
    // are different claims: "sold 40 times" versus "40 purchase events recorded".
    DB::table('order_items')->delete();
    DB::table('orders')->delete();

    $run = (new SalesTrendAnalyzer())->run();
    $report = $run->reports->first();

    expect($report->data['source'])->toBe('behaviours')
        ->and($report->body_markdown)->toContain('not completed orders')
        ->and($report->body_markdown)->toContain('purchase events');
});

it('ranks best sellers by revenue when it has orders', function () {
    $run = (new SalesTrendAnalyzer())->run();
    $sellers = $run->reports->first()->data['top_sellers'];

    $revenues = array_column($sellers, 'revenue');

    expect($revenues)->not->toBeEmpty()
        ->and($revenues)->toBe(collect($revenues)->sortDesc()->values()->all());
});

it('excludes cancelled orders from sales', function () {
    $cancelledTotal = (float) DB::table('order_items')
        ->join('orders', 'orders.id', '=', 'order_items.order_id')
        ->where('orders.status', 'canceled')
        ->sum('order_items.total');

    $run = (new SalesTrendAnalyzer())->run(3650);
    $reported = array_sum(array_column($run->reports->first()->data['top_sellers'], 'revenue'));

    $allTotal = (float) DB::table('order_items')->sum('order_items.total');

    expect($cancelledTotal)->toBeGreaterThan(0.0)
        ->and($reported)->toBeLessThan($allTotal);
});

it('reports no percentage when the previous week had nothing to compare against', function () {
    // "+100%" against a baseline of zero is a number where there is no
    // comparison to make.
    DB::table('orders')->delete();
    DB::table('user_behaviors')->delete();

    $run = (new SalesTrendAnalyzer())->run();
    $trend = $run->reports->first()->data['week_over_week'];

    expect($trend['change_percent'])->toBeNull()
        ->and($run->reports->first()->body_markdown)->toContain('no percentage');
});

it('only flags a product as unconverted when it had enough views', function () {
    $stalled = (new SalesTrendAnalyzer())->run()->reports->first()->data['attention_without_sales'];

    foreach ($stalled as $product) {
        expect($product['views'])->toBeGreaterThanOrEqual(10)
            ->and($product['purchases'])->toBe(0);
    }
});
