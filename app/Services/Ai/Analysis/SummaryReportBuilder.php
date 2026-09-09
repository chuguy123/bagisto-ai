<?php

namespace App\Services\Ai\Analysis;

use App\Enums\AiAnalysisType;
use App\Models\AiAnalysisRun;
use App\Models\AiProductInsight;
use App\Models\AiReport;
use App\Services\Ai\AiRequest;
use App\Services\Ai\MeteredAnalyst;
use App\Services\Contracts\AiAnalystInterface;
use RuntimeException;

/**
 * Turns the three analyses into one briefing a shop owner can act on.
 *
 * This is the one place a model writes prose, and it is given nothing but the
 * numbers we computed. It is explicitly forbidden from adding figures of its
 * own: every claim in the summary has to be traceable to a row in our tables.
 */
class SummaryReportBuilder
{
    private const SYSTEM_PROMPT = <<<'TXT'
        You brief the owner of an online shop. You are given findings already
        computed from the shop's own database.

        Use ONLY the numbers provided. Never introduce a figure that is not in
        the input, never estimate, and never describe an industry benchmark —
        you have no access to one. If the input does not answer something, say it
        is not measured.

        Money is in the currency given as "currency" in the input. State that
        currency and no other — do not convert, and do not switch symbol because
        of the spelling convention below.

        Write in British English, in short paragraphs under clear headings. Lead
        with what changed and what to do about it, not with method. Where the
        input marks a caveat (a partial run, a metric based on browsing events
        rather than orders, prices unusual for a category rather than wrong),
        carry that caveat into your text — do not quietly upgrade it into a
        stronger claim.

        End with "What to do next": at most five concrete actions, each tied to
        a specific product or number from the input.
        TXT;

    public function __construct(private readonly AiAnalystInterface $analyst) {}

    public function build(?float $budgetUsd = null): AiAnalysisRun
    {
        $findings = $this->gather();

        if ($findings !== []) {
            // Without this the model picks a currency to match the prose style
            // and silently restates dollar figures as pounds.
            $findings = ['currency' => $this->currency()] + $findings;
        }

        if ($findings === [] || array_keys($findings) === ['currency']) {
            throw new RuntimeException(
                'Nothing to summarise. Run ai:analyze-products, ai:analyze-prices '
                .'and ai:analyze-sales first.'
            );
        }

        $run = AiAnalysisRun::start(
            AiAnalysisType::Summary,
            scope: ['sources' => array_keys($findings)],
            budgetUsd: $budgetUsd,
            itemsTotal: 1,
        );

        $metered = new MeteredAnalyst($this->analyst, $run);

        $result = $metered->complete(new AiRequest(
            systemPrompt: self::SYSTEM_PROMPT,
            userPrompt: json_encode($findings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            model: config('ai.summary_model'),
            maxOutputTokens: 1200,
        ));

        AiReport::create([
            'run_id' => $run->id,
            'type' => AiAnalysisType::Summary,
            'title' => 'Store briefing',
            'body_markdown' => $result->text ?? '',
            'data' => $findings,
        ]);

        $run->update(['items_processed' => 1, 'model' => $result->model]);
        $run->refresh();
        $run->finish();

        return $run->refresh();
    }

    private function currency(): string
    {
        return \Illuminate\Support\Facades\DB::table('orders')
            ->orderByDesc('id')
            ->value('order_currency_code')
            ?? config('app.currency', 'USD');
    }

    /**
     * The latest finding of each kind, reduced to what fits in a prompt.
     *
     * @return array<string, mixed>
     */
    private function gather(): array
    {
        $findings = [];

        if ($copy = $this->copyFindings()) {
            $findings['product_copy'] = $copy;
        }

        foreach ([AiAnalysisType::PriceAnomaly, AiAnalysisType::SalesTrends] as $type) {
            $report = AiReport::where('type', $type)->latest('id')->first();

            if (! $report) {
                continue;
            }

            $findings[$type->value] = $this->trim($type, $report->data ?? []);
        }

        return $findings;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function copyFindings(): ?array
    {
        $run = AiAnalysisRun::where('type', AiAnalysisType::ProductQuality)
            ->whereNotNull('finished_at')
            ->latest('id')
            ->first();

        if (! $run) {
            return null;
        }

        $insights = AiProductInsight::where('run_id', $run->id)->get();

        if ($insights->isEmpty()) {
            return null;
        }

        $average = fn (string $key) => round(
            $insights->avg(fn ($i) => $i->scores[$key] ?? null) ?? 0,
            2
        );

        return [
            'products_graded' => $insights->count(),
            // Carried through so the model can say the picture is partial rather
            // than presenting a sample as the whole catalogue.
            'products_not_reached' => $run->itemsSkipped(),
            'stopped_because' => $run->stop_reason?->value,
            'average_scores' => [
                'informativeness' => $average('informativeness'),
                'completeness' => $average('completeness'),
                'clarity' => $average('clarity'),
                'uniqueness' => $average('uniqueness'),
            ],
            'weakest_products' => $insights
                ->sortBy(fn ($i) => array_sum([
                    $i->scores['informativeness'] ?? 0,
                    $i->scores['completeness'] ?? 0,
                    $i->scores['uniqueness'] ?? 0,
                ]))
                ->take(10)
                ->map(fn ($i) => [
                    'product_id' => $i->product_id,
                    'scores' => $i->scores,
                    'issues' => array_slice($i->issues ?? [], 0, 3),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Long lists are cut down before they reach the prompt: the top of each is
     * what a briefing can use, and the rest is tokens spent to be ignored.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function trim(AiAnalysisType $type, array $data): array
    {
        return match ($type) {
            AiAnalysisType::PriceAnomaly => [
                'products_compared' => $data['products'] ?? null,
                'anomaly_count' => count($data['anomalies'] ?? []),
                'caveat' => 'Unusual for its category, not necessarily wrong.',
                'top_anomalies' => array_slice($data['anomalies'] ?? [], 0, 10),
                'categories_not_assessed' => array_column($data['skipped_categories'] ?? [], 'category'),
            ],
            AiAnalysisType::SalesTrends => [
                'source' => $data['source'] ?? null,
                'window_days' => $data['window_days'] ?? null,
                'week_over_week' => $data['week_over_week'] ?? null,
                'top_sellers' => array_slice($data['top_sellers'] ?? [], 0, 10),
                'attention_without_sales' => array_slice($data['attention_without_sales'] ?? [], 0, 10),
                'untouched_products' => $data['untouched_products'] ?? null,
            ],
            default => $data,
        };
    }
}
