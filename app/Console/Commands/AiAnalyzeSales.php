<?php

namespace App\Console\Commands;

use App\Services\Ai\Analysis\SalesTrendAnalyzer;
use Illuminate\Console\Command;

class AiAnalyzeSales extends Command
{
    protected $signature = 'ai:analyze-sales
        {--days=30 : Window to analyse}
        {--show : Print the full report}';

    protected $description = 'Report what sells, what stalls and what nobody touches (no API calls, no cost)';

    public function handle(SalesTrendAnalyzer $analyzer): int
    {
        $run = $analyzer->run((int) $this->option('days'));
        $report = $run->reports()->first();
        $data = $report->data ?? [];

        if (($data['source'] ?? null) !== 'orders') {
            $this->warn(
                'Based on recorded browsing events, not completed orders — this store has too '
                .'few orders. "Purchases" means an event was recorded, not revenue.'
            );
        }

        $this->newLine();
        $this->table(['', ''], [
            ['run id', $run->id],
            ['window', $data['window_days'].' days'],
            ['products with activity', $run->items_processed],
            ['best sellers listed', count($data['top_sellers'] ?? [])],
            ['looked at, never bought', count($data['attention_without_sales'] ?? [])],
            ['no interaction at all', $data['untouched_products'] ?? 0],
        ]);

        if ($this->option('show')) {
            $this->newLine();
            $this->line($report->body_markdown);
        } else {
            $this->newLine();
            $this->line("Full report: report id {$report->id} (rerun with --show)");
        }

        return self::SUCCESS;
    }
}
