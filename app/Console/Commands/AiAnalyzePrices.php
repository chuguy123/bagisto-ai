<?php

namespace App\Console\Commands;

use App\Services\Ai\Analysis\PriceAnomalyAnalyzer;
use Illuminate\Console\Command;

class AiAnalyzePrices extends Command
{
    protected $signature = 'ai:analyze-prices {--show : Print the full report}';

    protected $description = 'Find prices that sit outside their category range (no API calls, no cost)';

    public function handle(PriceAnomalyAnalyzer $analyzer): int
    {
        $run = $analyzer->run();
        $report = $run->reports()->first();
        $data = $report->data ?? [];

        $this->info('Done — this analysis is arithmetic, so it cost nothing.');
        $this->newLine();
        $this->table(['', ''], [
            ['run id', $run->id],
            ['products compared', $run->items_processed],
            ['product-category comparisons', $data['comparisons'] ?? 0],
            ['anomalies found', count($data['anomalies'] ?? [])],
            ['categories not assessed', count($data['skipped_categories'] ?? [])],
        ]);

        $this->newLine();
        $this->line('<fg=gray>Unusual for its category is not the same as wrong — a broad</>');
        $this->line('<fg=gray>category mixes cheap and premium goods. Treat this as a shortlist.</>');

        if ($this->option('show')) {
            $this->newLine();
            $this->line($report->body_markdown);

            return self::SUCCESS;
        }

        foreach (array_slice($data['anomalies'] ?? [], 0, 10) as $a) {
            $this->line(sprintf(
                '  #%d %s — %.2f in %s (median %.2f, %sx, %s)',
                $a['product_id'],
                mb_strimwidth($a['name'], 0, 40, '…'),
                $a['price'],
                $a['category'],
                $a['category_median'],
                $a['times_median'] ?? '?',
                $a['direction']
            ));
        }

        $this->newLine();
        $this->line("Full report: report id {$report->id} (rerun with --show)");

        return self::SUCCESS;
    }
}
