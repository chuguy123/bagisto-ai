<?php

namespace App\Jobs;

use App\Enums\AiAnalysisType;
use App\Exceptions\Ai\BudgetExhausted;
use App\Models\AiAnalysisRun;
use App\Services\Ai\Analysis\ProductQualityAnalyzer;
use App\Services\Contracts\AiAnalystInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Re-grades one product's copy after it changed.
 *
 * On the `ai` queue, which Horizon runs with very few processes: the provider
 * rate-limits, and a dozen parallel workers would spend the run's budget on
 * 429s rather than on analysis.
 */
class AnalyzeProductCopy implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** Widening gaps: a rate limit does not clear because we asked again at once. */
    public array $backoff = [10, 60, 180];

    public function __construct(public readonly int $productId)
    {
        $this->onQueue('ai');
    }

    public function handle(AiAnalystInterface $analyst): void
    {
        try {
            $run = (new ProductQualityAnalyzer($analyst))->run(
                ['product_ids' => [$this->productId]],
                budgetUsd: (float) config('ai.run_budget_usd'),
            );
        } catch (BudgetExhausted $e) {
            // Nothing to retry: the answer will not change until someone raises
            // the budget, so failing loudly beats three more identical attempts.
            Log::warning("AnalyzeProductCopy skipped product {$this->productId}: ".$e->getMessage());

            return;
        }

        Log::info(sprintf(
            'AnalyzeProductCopy product %d: %s (run %d, %s)',
            $this->productId,
            $run->items_processed > 0 ? 'analysed' : 'unchanged, served from cache',
            $run->id,
            $run->cost_usd,
        ));
    }

    /**
     * A single-product run left behind by a failed job is noise in the ledger.
     */
    public function failed(\Throwable $e): void
    {
        Log::error("AnalyzeProductCopy failed for product {$this->productId}: ".$e->getMessage());

        AiAnalysisRun::where('type', AiAnalysisType::ProductQuality)
            ->where('scope->product_ids', [$this->productId])
            ->whereNull('finished_at')
            ->each(fn (AiAnalysisRun $run) => $run->fail($e->getMessage()));
    }
}
