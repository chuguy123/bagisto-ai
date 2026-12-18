<?php

namespace App\Services\Ai;

use App\Exceptions\Ai\BudgetExhausted;
use App\Exceptions\Ai\UnpricedModel;
use App\Models\AiAnalysisRun;
use App\Services\Contracts\AiAnalystInterface;

/**
 * Wraps an analyst so every call is billed to a run before it happens.
 *
 * A decorator rather than a helper the caller remembers to invoke: metering and
 * the budget check live on the same object as the call, so there is no code path
 * that spends money without recording it.
 */
class MeteredAnalyst implements AiAnalystInterface
{
    public function __construct(
        private readonly AiAnalystInterface $inner,
        private readonly AiAnalysisRun $run,
    ) {}

    public function complete(AiRequest $request): AiResult
    {
        $this->guardBudget($request->resolveModel());

        $result = $this->inner->complete($request);

        $this->run->recordUsage(
            $result->promptTokens,
            $result->completionTokens,
            $result->costUsd ?? 0.0,
        );

        return $result;
    }

    /**
     * Both refusals happen *before* the call — after it, the money is gone.
     */
    private function guardBudget(string $model): void
    {
        if ($this->run->budget_usd === null) {
            return;
        }

        if (UsageCost::forTokens($model, 1, 1) === null) {
            throw UnpricedModel::for($model);
        }

        $this->run->refresh();

        if ($this->run->budgetExhausted()) {
            throw BudgetExhausted::for((float) $this->run->cost_usd, (float) $this->run->budget_usd);
        }
    }
}
