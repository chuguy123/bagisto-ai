<?php

namespace App\Console\Commands;

use App\Models\AiProductInsight;
use App\Services\Ai\Analysis\ProductQualityAnalyzer;
use App\Services\Ai\FakeAiAnalyst;
use App\Services\Ai\UsageCost;
use App\Services\Contracts\AiAnalystInterface;
use Illuminate\Console\Command;

class AiAnalyzeProducts extends Command
{
    protected $signature = 'ai:analyze-products
        {--limit= : Analyse at most this many products}
        {--category= : Restrict to one category id}
        {--budget= : Spend cap in USD for this run (default: config ai.run_budget_usd)}
        {--no-budget : Run uncapped — deliberate, and it will say so}
        {--fake : Use canned replies instead of the API, to rehearse for free}';

    protected $description = 'Grade product copy and record what it cost';

    public function handle(): int
    {
        $budget = match (true) {
            (bool) $this->option('no-budget') => null,
            $this->option('budget') !== null => (float) $this->option('budget'),
            default => (float) config('ai.run_budget_usd'),
        };

        $scope = array_filter([
            'limit' => $this->option('limit') ? (int) $this->option('limit') : null,
            'category_id' => $this->option('category') ? (int) $this->option('category') : null,
        ], fn ($v) => $v !== null);

        $analyst = $this->option('fake')
            ? FakeAiAnalyst::returning([
                'informativeness' => 2,
                'completeness' => 2,
                'clarity' => 3,
                'issues' => ['Canned reply from --fake'],
                'suggestion' => 'Canned suggestion.',
            ], costUsd: 0.0)
            : app(AiAnalystInterface::class);

        if ($budget === null) {
            $this->warn('Running without a spend cap.');
        } else {
            $this->line('Budget: $'.number_format($budget, 2));
        }

        $run = (new ProductQualityAnalyzer($analyst))->run($scope, $budget);

        $this->newLine();
        $this->table(['', ''], [
            ['run id', $run->id],
            ['products in scope', $run->items_total],
            ['analysed now', $run->items_processed],
            ['reused from cache', $run->items_from_cache],
            ['not reached', $run->itemsSkipped()],
            ['tokens', $run->prompt_tokens.' in / '.$run->completion_tokens.' out'],
            ['spent', UsageCost::format((float) $run->cost_usd)],
            ['stopped because', $run->stop_reason?->value ?? 'finished the scope'],
        ]);

        // A partial run must not be mistaken for a verdict on the whole catalogue.
        if ($run->itemsSkipped() > 0) {
            $this->warn(sprintf(
                'Partial run: %d of %d products were never analysed (%s). '
                .'Do not read this as a picture of the whole catalogue.',
                $run->itemsSkipped(),
                $run->items_total,
                $run->stop_reason?->value ?? 'unknown reason'
            ));
        }

        $this->showWorst($run->id);

        return self::SUCCESS;
    }

    private function showWorst(int $runId): void
    {
        $worst = AiProductInsight::where('run_id', $runId)->get()
            ->sortBy(fn ($i) => array_sum(array_filter([
                $i->scores['informativeness'] ?? 0,
                $i->scores['completeness'] ?? 0,
                $i->scores['clarity'] ?? 0,
                $i->scores['uniqueness'] ?? 0,
            ], 'is_numeric')))
            ->take(10);

        if ($worst->isEmpty()) {
            return;
        }

        $this->newLine();
        $this->line('<fg=yellow>Weakest copy in this run</>');
        $this->table(
            ['product', 'info', 'compl', 'clarity', 'uniq', 'first issue'],
            $worst->map(fn ($i) => [
                $i->product_id,
                $i->scores['informativeness'] ?? '—',
                $i->scores['completeness'] ?? '—',
                $i->scores['clarity'] ?? '—',
                $i->scores['uniqueness'] ?? '—',
                mb_strimwidth((string) ($i->issues[0] ?? ''), 0, 60, '…'),
            ])->all()
        );
    }
}
