<?php

namespace App\Console\Commands;

use App\Enums\AiAnalysisType;
use App\Models\AiReport;
use App\Services\Ai\Analysis\SummaryReportBuilder;
use App\Services\Ai\UsageCost;
use App\Services\Contracts\AiAnalystInterface;
use Illuminate\Console\Command;
use RuntimeException;

class AiReportCommand extends Command
{
    protected $signature = 'ai:report
        {id? : Print this report}
        {--summarise : Write a fresh briefing from the latest analyses}
        {--budget= : Spend cap for the briefing in USD}';

    protected $description = 'List analysis reports, print one, or write a briefing across all three';

    public function handle(): int
    {
        if ($this->option('summarise')) {
            return $this->summarise();
        }

        if ($id = $this->argument('id')) {
            return $this->show((int) $id);
        }

        return $this->listReports();
    }

    private function summarise(): int
    {
        $budget = $this->option('budget') !== null
            ? (float) $this->option('budget')
            : (float) config('ai.run_budget_usd');

        try {
            $run = (new SummaryReportBuilder(app(AiAnalystInterface::class)))->build($budget);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $report = $run->reports()->first();

        $this->info('Briefing written.');
        $this->line('  report id: '.$report->id);
        $this->line('  model:     '.$run->model);
        $this->line('  cost:      '.UsageCost::format((float) $run->cost_usd));
        $this->newLine();
        $this->line($report->body_markdown);

        return self::SUCCESS;
    }

    private function show(int $id): int
    {
        $report = AiReport::find($id);

        if (! $report) {
            $this->error("No report with id {$id}.");

            return self::FAILURE;
        }

        $this->line($report->body_markdown);

        return self::SUCCESS;
    }

    private function listReports(): int
    {
        $reports = AiReport::with('run')->latest('id')->limit(20)->get();

        if ($reports->isEmpty()) {
            $this->warn('No reports yet. Try ai:analyze-prices, ai:analyze-sales or ai:analyze-products.');

            return self::SUCCESS;
        }

        $this->table(
            ['id', 'type', 'title', 'cost', 'created'],
            $reports->map(fn (AiReport $r) => [
                $r->id,
                $r->type->value,
                mb_strimwidth($r->title, 0, 40, '…'),
                UsageCost::format((float) ($r->run?->cost_usd ?? 0)),
                $r->created_at->diffForHumans(),
            ])->all()
        );

        $this->line('Print one with: php artisan ai:report {id}');

        return self::SUCCESS;
    }
}
