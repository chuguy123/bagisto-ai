<?php

use App\Enums\AiAnalysisType;
use App\Enums\AiStopReason;
use App\Models\AiAnalysisRun;
use App\Models\AiProductInsight;
use App\Models\AiReport;
use App\Services\Ai\Analysis\SummaryReportBuilder;
use App\Services\Ai\AiResult;
use App\Services\Ai\FakeAiAnalyst;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config([
        'ai.pricing' => ['gpt-4o' => ['input' => 1.0, 'output' => 10.0]],
        'ai.summary_model' => 'gpt-4o',
    ]);
});

function summarising(): FakeAiAnalyst
{
    return new FakeAiAnalyst([
        new AiResult('gpt-4o', 900, 400, 0.005, text: '# Briefing\n\nAll quiet.'),
    ]);
}

it('refuses to summarise when nothing has been analysed', function () {
    AiReport::query()->delete();
    AiAnalysisRun::query()->delete();

    expect(fn () => (new SummaryReportBuilder(summarising()))->build(1.0))
        ->toThrow(RuntimeException::class, 'Nothing to summarise');
});

it('feeds the briefing only findings we computed', function () {
    $analyst = summarising();
    (new SummaryReportBuilder($analyst))->build(1.0);

    $prompt = json_decode($analyst->requests[0]->userPrompt, true);

    expect($prompt)->toBeArray()
        ->and(array_keys($prompt))->toContain('currency');
});

it('tells the briefing which currency the figures are in', function () {
    // Left unstated, the model matches the currency to the prose style and
    // restates dollar amounts as pounds.
    $analyst = summarising();
    (new SummaryReportBuilder($analyst))->build(1.0);

    $prompt = json_decode($analyst->requests[0]->userPrompt, true);
    $expected = DB::table('orders')->orderByDesc('id')->value('order_currency_code');

    expect($prompt['currency'])->toBe($expected)
        ->and($analyst->requests[0]->systemPrompt)->toContain('currency given as');
});

it('forbids the briefing from inventing figures or benchmarks', function () {
    $analyst = summarising();
    (new SummaryReportBuilder($analyst))->build(1.0);

    $system = $analyst->requests[0]->systemPrompt;

    expect($system)->toContain('Use ONLY the numbers provided')
        ->and($system)->toContain('never describe an industry benchmark');
});

it('passes a partial copy run through to the briefing as partial', function () {
    // If "we only managed 3 of 1000 products" is dropped here, the briefing
    // describes a sample as though it were the catalogue.
    AiProductInsight::query()->delete();

    $run = AiAnalysisRun::factory()->create([
        'type' => AiAnalysisType::ProductQuality,
        'items_total' => 1000,
        'items_processed' => 3,
        'items_from_cache' => 0,
        'stop_reason' => AiStopReason::BudgetExhausted,
        'finished_at' => now(),
    ]);

    AiProductInsight::factory()->count(3)->create([
        'run_id' => $run->id,
        'product_id' => fn () => DB::table('products')->inRandomOrder()->value('id'),
    ]);

    $analyst = summarising();
    (new SummaryReportBuilder($analyst))->build(1.0);

    $prompt = json_decode($analyst->requests[0]->userPrompt, true);

    expect($prompt['product_copy']['products_not_reached'])->toBe(997)
        ->and($prompt['product_copy']['stopped_because'])->toBe('budget_exhausted');
});

it('bills the briefing to its own run', function () {
    $run = (new SummaryReportBuilder(summarising()))->build(1.0);

    expect($run->type)->toBe(AiAnalysisType::Summary)
        ->and((float) $run->cost_usd)->toBe(0.005)
        ->and($run->reports)->toHaveCount(1)
        ->and($run->reports->first()->body_markdown)->toContain('Briefing');
});

it('serves reports only behind the internal key', function () {
    // These carry the shop's revenue. Every registered customer holds a Sanctum
    // token, so customer auth would be the wrong door.
    $this->getJson('/api/v1/internal/ai/reports')->assertStatus(401);
});

it('lists and shows reports for an internal caller', function () {
    config(['services.internal_api.key' => 'test-internal-key']);
    $report = AiReport::factory()->create();

    $headers = ['Authorization' => 'Bearer test-internal-key'];

    $this->getJson('/api/v1/internal/ai/reports', $headers)
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'type', 'title']]]);

    $this->getJson("/api/v1/internal/ai/reports/{$report->id}", $headers)
        ->assertOk()
        ->assertJsonPath('id', $report->id)
        ->assertJsonStructure(['run' => ['items_not_reached', 'is_partial', 'stop_reason']]);
});

it('says plainly in the API when a run was partial', function () {
    config(['services.internal_api.key' => 'test-internal-key']);

    $run = AiAnalysisRun::factory()->create([
        'items_total' => 100,
        'items_processed' => 10,
        'items_from_cache' => 0,
        'stop_reason' => AiStopReason::BudgetExhausted,
    ]);
    $report = AiReport::factory()->create(['run_id' => $run->id]);

    $this->getJson("/api/v1/internal/ai/reports/{$report->id}", ['Authorization' => 'Bearer test-internal-key'])
        ->assertOk()
        ->assertJsonPath('run.is_partial', true)
        ->assertJsonPath('run.items_not_reached', 90);
});
