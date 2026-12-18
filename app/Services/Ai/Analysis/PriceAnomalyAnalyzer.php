<?php

namespace App\Services\Ai\Analysis;

use App\Enums\AiAnalysisType;
use App\Models\AiAnalysisRun;
use App\Models\AiReport;
use Illuminate\Support\Facades\DB;

/**
 * Finds prices that sit oddly against the rest of their category.
 *
 * No language model is involved, and none should be: the plan asked for
 * "comparison with the market", but we have no source of market prices, and a
 * model asked for them returns invented figures that read as authoritative.
 * What we can check honestly is a price against the distribution of its own
 * category, which is arithmetic — free, exact, and reproducible.
 */
class PriceAnomalyAnalyzer
{
    /**
     * Below this many products a quartile says nothing, so the category is
     * reported as skipped rather than mined for spurious outliers.
     */
    private const MIN_CATEGORY_SIZE = 8;

    /** Tukey's fence. 1.5 is the conventional "outlier", 3.0 would be "far out". */
    private const IQR_MULTIPLIER = 1.5;

    public function run(): AiAnalysisRun
    {
        $byCategory = $this->fetchPricesByCategory();

        $run = AiAnalysisRun::start(
            AiAnalysisType::PriceAnomaly,
            itemsTotal: array_sum(array_map('count', $byCategory)),
        );

        $anomalies = [];
        $skipped = [];
        $examined = 0;
        $examinedProducts = [];

        foreach ($byCategory as $category => $products) {
            if (count($products) < self::MIN_CATEGORY_SIZE) {
                $skipped[] = ['category' => $category, 'products' => count($products)];

                continue;
            }

            $examined += count($products);
            foreach ($products as $product) {
                $examinedProducts[$product['product_id']] = true;
            }

            $stats = $this->quartiles(array_column($products, 'price'));

            foreach ($products as $product) {
                $direction = match (true) {
                    $product['price'] < $stats['lower_fence'] => 'below',
                    $product['price'] > $stats['upper_fence'] => 'above',
                    default => null,
                };

                if ($direction === null) {
                    continue;
                }

                $anomalies[] = [
                    'product_id' => $product['product_id'],
                    'name' => $product['name'],
                    'category' => $category,
                    'price' => round($product['price'], 2),
                    'category_median' => round($stats['median'], 2),
                    'category_q1' => round($stats['q1'], 2),
                    'category_q3' => round($stats['q3'], 2),
                    'direction' => $direction,
                    'times_median' => $stats['median'] > 0
                        ? round($product['price'] / $stats['median'], 2)
                        : null,
                ];
            }
        }

        usort($anomalies, fn ($a, $b) => ($b['times_median'] ?? 0) <=> ($a['times_median'] ?? 0));

        // items_processed counts distinct products; $examined counts
        // product-category pairs, which is larger because a product is judged
        // in every category it belongs to. Reporting pairs as "products" would
        // claim a catalogue twice its real size.
        $run->update(['items_processed' => count($examinedProducts)]);
        $run->refresh();

        AiReport::create([
            'run_id' => $run->id,
            'type' => AiAnalysisType::PriceAnomaly,
            'title' => 'Price anomalies by category',
            'body_markdown' => $this->render($anomalies, $skipped, $examined, count($examinedProducts)),
            'data' => [
                'anomalies' => $anomalies,
                'skipped_categories' => $skipped,
                'comparisons' => $examined,
                'products' => count($examinedProducts),
            ],
        ]);

        $run->finish();

        return $run->refresh();
    }

    /**
     * Quartiles by linear interpolation, on a sorted copy.
     *
     * @param  list<float>  $prices
     * @return array{q1: float, median: float, q3: float, lower_fence: float, upper_fence: float}
     */
    public function quartiles(array $prices): array
    {
        sort($prices);

        $percentile = function (float $p) use ($prices): float {
            $index = $p * (count($prices) - 1);
            $low = (int) floor($index);
            $high = (int) ceil($index);

            if ($low === $high) {
                return (float) $prices[$low];
            }

            return $prices[$low] + ($index - $low) * ($prices[$high] - $prices[$low]);
        };

        $q1 = $percentile(0.25);
        $q3 = $percentile(0.75);
        $iqr = $q3 - $q1;

        return [
            'q1' => $q1,
            'median' => $percentile(0.5),
            'q3' => $q3,
            'lower_fence' => $q1 - self::IQR_MULTIPLIER * $iqr,
            'upper_fence' => $q3 + self::IQR_MULTIPLIER * $iqr,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $anomalies
     * @param  list<array{category: string, products: int}>  $skipped
     */
    private function render(array $anomalies, array $skipped, int $comparisons, int $products): string
    {
        $lines = ['# Price anomalies', ''];

        $lines[] = sprintf(
            'Compared %d distinct products in %d product-category pairs against the price '
            .'distribution of their own category (Tukey fence, %.1f x IQR). '
            .'No external market data is involved.',
            $products,
            $comparisons,
            self::IQR_MULTIPLIER
        );
        $lines[] = '';
        $lines[] = '> An entry here means the price is unusual **for its category**, not that it '
            .'is wrong. A broad category mixes cheap and premium goods, so a genuinely '
            .'expensive product will appear — read this as a shortlist to check, not a list '
            .'of errors.';
        $lines[] = '';

        if ($anomalies === []) {
            $lines[] = 'No prices fell outside their category range.';
        } else {
            $lines[] = sprintf('Found %d price(s) outside the expected range.', count($anomalies));
            $lines[] = '';
            $lines[] = '| Product | Category | Price | Category median | vs median | Direction |';
            $lines[] = '|---|---|---:|---:|---:|---|';

            foreach (array_slice($anomalies, 0, 50) as $a) {
                $lines[] = sprintf(
                    '| %s (#%d) | %s | %.2f | %.2f | %sx | %s |',
                    $a['name'],
                    $a['product_id'],
                    $a['category'],
                    $a['price'],
                    $a['category_median'],
                    $a['times_median'] ?? '—',
                    $a['direction']
                );
            }

            if (count($anomalies) > 50) {
                $lines[] = '';
                $lines[] = sprintf('_%d further anomalies omitted from this table._', count($anomalies) - 50);
            }
        }

        // Categories too small to judge are named rather than dropped: silence
        // here would read as "nothing wrong in those categories".
        if ($skipped !== []) {
            $lines[] = '';
            $lines[] = sprintf(
                '## Not assessed (fewer than %d products)',
                self::MIN_CATEGORY_SIZE
            );
            $lines[] = '';

            foreach ($skipped as $s) {
                $lines[] = sprintf('- %s — %d product(s)', $s['category'], $s['products']);
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<string, list<array{product_id: int, name: string, price: float}>>
     */
    private function fetchPricesByCategory(): array
    {
        $rows = DB::table('product_flat')
            ->join('product_categories', 'product_categories.product_id', '=', 'product_flat.product_id')
            ->join('category_translations', function ($join) {
                $join->on('category_translations.category_id', '=', 'product_categories.category_id')
                    ->where('category_translations.locale', '=', 'en');
            })
            ->where('product_flat.status', 1)
            ->whereNotNull('product_flat.price')
            ->select(
                'product_flat.product_id',
                'product_flat.name',
                'product_flat.price',
                'category_translations.name as category',
            )
            ->get();

        $byCategory = [];

        foreach ($rows as $row) {
            // A product in a leaf and its parent is judged in both, on purpose:
            // it may be normal for the leaf and an outlier for the wider set.
            $byCategory[$row->category][] = [
                'product_id' => (int) $row->product_id,
                'name' => (string) $row->name,
                'price' => (float) $row->price,
            ];
        }

        return $byCategory;
    }
}
