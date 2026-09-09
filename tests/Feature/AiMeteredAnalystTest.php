<?php

use App\Enums\AiAnalysisType;
use App\Exceptions\Ai\BudgetExhausted;
use App\Exceptions\Ai\UnpricedModel;
use App\Models\AiAnalysisRun;
use App\Services\Ai\AiRequest;
use App\Services\Ai\AiResult;
use App\Services\Ai\FakeAiAnalyst;
use App\Services\Ai\MeteredAnalyst;

beforeEach(function () {
    config([
        'ai.pricing' => ['test-model' => ['input' => 1.00, 'output' => 10.00]],
        'ai.model' => 'test-model',
    ]);
});

function gradeRequest(string $model = 'test-model'): AiRequest
{
    return new AiRequest(
        systemPrompt: 'You grade product copy.',
        userPrompt: 'Chair — a chair.',
        jsonSchema: ['type' => 'object'],
        model: $model,
    );
}

it('bills every call to the run', function () {
    $run = AiAnalysisRun::start(AiAnalysisType::ProductQuality, budgetUsd: 1.0);
    $analyst = new MeteredAnalyst(FakeAiAnalyst::returning(['ok' => true], costUsd: 0.002), $run);

    $analyst->complete(gradeRequest());
    $analyst->complete(gradeRequest());

    $run->refresh();

    expect($run->prompt_tokens)->toBe(200)
        ->and($run->completion_tokens)->toBe(100)
        ->and((float) $run->cost_usd)->toBe(0.004);
});

it('stops before the call that would go over budget', function () {
    // The check has to happen first — after the call the money is already spent.
    $run = AiAnalysisRun::start(AiAnalysisType::ProductQuality, budgetUsd: 0.005);
    $inner = FakeAiAnalyst::returning(['ok' => true], costUsd: 0.003);
    $analyst = new MeteredAnalyst($inner, $run);

    $analyst->complete(gradeRequest());   // 0.003
    $analyst->complete(gradeRequest());   // 0.006 — over, but this one was allowed to run

    expect(fn () => $analyst->complete(gradeRequest()))->toThrow(BudgetExhausted::class);

    // Third call never reached the model.
    expect($inner->requests)->toHaveCount(2);
});

it('refuses a budgeted run on a model with no known price', function () {
    // Otherwise every call would cost "0.0" and the cap would never trigger.
    $run = AiAnalysisRun::start(AiAnalysisType::ProductQuality, budgetUsd: 1.0);
    $inner = FakeAiAnalyst::returning(['ok' => true]);

    expect(fn () => (new MeteredAnalyst($inner, $run))->complete(gradeRequest('mystery-model')))
        ->toThrow(UnpricedModel::class);

    expect($inner->requests)->toBeEmpty();
});

it('allows an unpriced model when the run has no budget', function () {
    $run = AiAnalysisRun::start(AiAnalysisType::ProductQuality, budgetUsd: null);
    $analyst = new MeteredAnalyst(FakeAiAnalyst::returning(['ok' => true]), $run);

    expect(fn () => $analyst->complete(gradeRequest('mystery-model')))->not->toThrow(UnpricedModel::class);
});

it('records a call whose cost is unknown as zero but still counts its tokens', function () {
    $run = AiAnalysisRun::start(AiAnalysisType::ProductQuality, budgetUsd: null);
    $inner = new FakeAiAnalyst([new AiResult('mystery-model', 70, 30, null, data: [])]);

    (new MeteredAnalyst($inner, $run))->complete(gradeRequest('mystery-model'));
    $run->refresh();

    expect($run->prompt_tokens)->toBe(70)
        ->and((float) $run->cost_usd)->toBe(0.0);
});

it('sees spending from other workers on the same run', function () {
    // Products are analysed by parallel queue workers sharing one run, so the
    // guard must read the current total, not the copy it loaded at construction.
    $run = AiAnalysisRun::start(AiAnalysisType::ProductQuality, budgetUsd: 0.01);
    $analyst = new MeteredAnalyst(FakeAiAnalyst::returning(['ok' => true], costUsd: 0.001), $run);

    AiAnalysisRun::find($run->id)->recordUsage(0, 0, 0.01);

    expect(fn () => $analyst->complete(gradeRequest()))->toThrow(BudgetExhausted::class);
});

it('defaults to the configured model when the request does not name one', function () {
    $run = AiAnalysisRun::start(AiAnalysisType::ProductQuality);
    $inner = FakeAiAnalyst::returning(['ok' => true]);

    (new MeteredAnalyst($inner, $run))->complete(new AiRequest('sys', 'user'));

    expect($inner->requests[0]->resolveModel())->toBe('test-model');
});
