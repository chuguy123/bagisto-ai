<?php

namespace App\Services\Ai\Analysis;

use App\Enums\AiAnalysisType;
use App\Enums\BehaviorEventType;
use App\Models\AiAnalysisRun;
use App\Models\AiReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What sells, what only gets looked at, and what nobody touches.
 *
 * Arithmetic over our own tables — no model call, so nothing to invent and
 * nothing to pay for.
 */
class SalesTrendAnalyzer
{
    /**
     * Below this many real orders the order tables say nothing useful, and we
     * fall back to recorded purchase behaviour. Which source was used is stated
     * in the report: "sold 40 times" and "40 purchase events were recorded" are
     * different claims and must not be presented as the same one.
     */
    private const MIN_ORDERS_FOR_ORDER_DATA = 20;

    /** A product needs this many views before "never bought" means anything. */
    private const MIN_VIEWS_TO_FLAG_NO_CONVERSION = 10;

    public function run(int $windowDays = 30): AiAnalysisRun
    {
        $since = Carbon::now()->subDays($windowDays);
        $usingOrders = DB::table('orders')->count() >= self::MIN_ORDERS_FOR_ORDER_DATA;

        $run = AiAnalysisRun::start(
            AiAnalysisType::SalesTrends,
            scope: ['window_days' => $windowDays, 'source' => $usingOrders ? 'orders' : 'behaviours'],
        );

        // Engagement always comes from behaviour events — orders do not record
        // views. Sales come from orders when there are enough of them. The two
        // are labelled separately in the report rather than blended into one
        // number that means neither.
        $funnel = $this->funnel($since, $usingOrders);
        $topSellers = $this->topSellers($funnel, $usingOrders);
        $noConversion = $this->attentionWithoutSales($funnel);
        $trend = $usingOrders ? $this->weekOverWeekOrders() : $this->weekOverWeekBehaviours();
        $untouched = $this->untouchedProducts($since);

        $run->update([
            'items_total' => count($funnel),
            'items_processed' => count($funnel),
        ]);
        $run->refresh();

        AiReport::create([
            'run_id' => $run->id,
            'type' => AiAnalysisType::SalesTrends,
            'title' => "Sales and engagement, last {$windowDays} days",
            'body_markdown' => $this->render(
                $topSellers, $noConversion, $trend, $untouched, $windowDays, $usingOrders
            ),
            'data' => [
                'source' => $usingOrders ? 'orders' : 'behaviours',
                'window_days' => $windowDays,
                'top_sellers' => $topSellers,
                'attention_without_sales' => $noConversion,
                'week_over_week' => $trend,
                'untouched_products' => count($untouched),
            ],
        ]);

        $run->finish();

        return $run->refresh();
    }

    /**
     * Views, cart adds and purchases per product in one pass.
     *
     * @return array<int, array{product_id: int, name: string, views: int, cart_adds: int, purchases: int}>
     */
    private function funnel(Carbon $since, bool $usingOrders = false): array
    {
        $rows = DB::table('user_behaviors')
            ->join('product_flat', 'product_flat.product_id', '=', 'user_behaviors.product_id')
            ->where('user_behaviors.created_at', '>=', $since)
            ->whereNotNull('user_behaviors.product_id')
            ->groupBy('user_behaviors.product_id', 'product_flat.name')
            ->select(
                'user_behaviors.product_id',
                'product_flat.name',
                DB::raw(sprintf(
                    "SUM(CASE WHEN event_type = '%s' THEN 1 ELSE 0 END) as views",
                    BehaviorEventType::ProductView->value
                )),
                DB::raw(sprintf(
                    "SUM(CASE WHEN event_type = '%s' THEN 1 ELSE 0 END) as cart_adds",
                    BehaviorEventType::CartAdd->value
                )),
                DB::raw(sprintf(
                    "SUM(CASE WHEN event_type = '%s' THEN 1 ELSE 0 END) as purchases",
                    BehaviorEventType::Purchase->value
                )),
            )
            ->get();

        $funnel = [];

        foreach ($rows as $row) {
            $funnel[(int) $row->product_id] = [
                'product_id' => (int) $row->product_id,
                'name' => (string) $row->name,
                'views' => (int) $row->views,
                'cart_adds' => (int) $row->cart_adds,
                'purchases' => (int) $row->purchases,
            ];
        }

        if ($usingOrders) {
            foreach ($this->soldFromOrders($since) as $productId => $sold) {
                if (! isset($funnel[$productId])) {
                    // Bought without a recorded view — still a sale.
                    $funnel[$productId] = [
                        'product_id' => $productId,
                        'name' => $sold['name'],
                        'views' => 0,
                        'cart_adds' => 0,
                        'purchases' => 0,
                    ];
                }

                $funnel[$productId]['purchases'] = $sold['qty'];
                $funnel[$productId]['revenue'] = $sold['revenue'];
            }
        }

        return $funnel;
    }

    /**
     * Units sold and revenue per product, from orders that were not cancelled.
     *
     * @return array<int, array{name: string, qty: int, revenue: float}>
     */
    private function soldFromOrders(Carbon $since): array
    {
        $rows = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.status', ['completed', 'processing', 'pending'])
            ->where('orders.created_at', '>=', $since)
            ->groupBy('order_items.product_id', 'order_items.name')
            ->select(
                'order_items.product_id',
                'order_items.name',
                DB::raw('SUM(order_items.qty_ordered) as qty'),
                DB::raw('SUM(order_items.total) as revenue'),
            )
            ->get();

        $sold = [];

        foreach ($rows as $row) {
            $sold[(int) $row->product_id] = [
                'name' => (string) $row->name,
                'qty' => (int) $row->qty,
                'revenue' => round((float) $row->revenue, 2),
            ];
        }

        return $sold;
    }

    /**
     * @param  array<int, array<string, mixed>>  $funnel
     * @return list<array<string, mixed>>
     */
    private function topSellers(array $funnel, bool $usingOrders = false, int $limit = 15): array
    {
        $sellers = array_filter($funnel, fn ($p) => $p['purchases'] > 0);

        // With real orders, rank by revenue — the store owner's question is
        // what earns, not what moves.
        usort($sellers, $usingOrders
            ? fn ($a, $b) => ($b['revenue'] ?? 0) <=> ($a['revenue'] ?? 0)
            : fn ($a, $b) => $b['purchases'] <=> $a['purchases']);

        return array_map(fn ($p) => $p + [
            'view_to_purchase' => $p['views'] > 0
                ? round($p['purchases'] / $p['views'] * 100, 1)
                : null,
        ], array_slice(array_values($sellers), 0, $limit));
    }

    /**
     * Products people look at and never buy — the actionable end of the funnel.
     *
     * @param  array<int, array<string, mixed>>  $funnel
     * @return list<array<string, mixed>>
     */
    private function attentionWithoutSales(array $funnel, int $limit = 15): array
    {
        $stalled = array_filter(
            $funnel,
            fn ($p) => $p['purchases'] === 0 && $p['views'] >= self::MIN_VIEWS_TO_FLAG_NO_CONVERSION
        );

        usort($stalled, fn ($a, $b) => $b['views'] <=> $a['views']);

        return array_slice(array_values($stalled), 0, $limit);
    }

    /**
     * @return array{current: int, previous: int, change_percent: float|null, revenue_current?: float, revenue_previous?: float}
     */
    private function weekOverWeekOrders(): array
    {
        $now = Carbon::now();

        $window = fn (Carbon $from, Carbon $to) => DB::table('orders')
            ->whereIn('status', ['completed', 'processing', 'pending'])
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('COUNT(*) as orders, COALESCE(SUM(grand_total), 0) as revenue')
            ->first();

        $current = $window($now->copy()->subDays(7), $now);
        $previous = $window($now->copy()->subDays(14), $now->copy()->subDays(7));

        return [
            'current' => (int) $current->orders,
            'previous' => (int) $previous->orders,
            'revenue_current' => round((float) $current->revenue, 2),
            'revenue_previous' => round((float) $previous->revenue, 2),
            'change_percent' => (int) $previous->orders > 0
                ? round(((int) $current->orders - (int) $previous->orders) / (int) $previous->orders * 100, 1)
                : null,
        ];
    }

    /**
     * @return array{current: int, previous: int, change_percent: float|null}
     */
    private function weekOverWeekBehaviours(): array
    {
        $now = Carbon::now();
        $count = fn (Carbon $from, Carbon $to) => DB::table('user_behaviors')
            ->where('event_type', BehaviorEventType::Purchase->value)
            ->whereBetween('created_at', [$from, $to])
            ->count();

        $current = $count($now->copy()->subDays(7), $now);
        $previous = $count($now->copy()->subDays(14), $now->copy()->subDays(7));

        return [
            'current' => $current,
            'previous' => $previous,
            // No baseline means no percentage. Reporting "+100%" against zero
            // would be a number where there is no comparison to make.
            'change_percent' => $previous > 0
                ? round(($current - $previous) / $previous * 100, 1)
                : null,
        ];
    }

    /**
     * @return list<int>
     */
    private function untouchedProducts(Carbon $since): array
    {
        return DB::table('product_flat')
            ->where('product_flat.status', 1)
            ->whereNotIn('product_flat.product_id', function ($query) use ($since) {
                $query->select('product_id')
                    ->from('user_behaviors')
                    ->whereNotNull('product_id')
                    ->where('created_at', '>=', $since);
            })
            ->distinct()
            ->pluck('product_flat.product_id')
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $topSellers
     * @param  list<array<string, mixed>>  $noConversion
     * @param  array{current: int, previous: int, change_percent: float|null}  $trend
     * @param  list<int>  $untouched
     */
    private function render(
        array $topSellers,
        array $noConversion,
        array $trend,
        array $untouched,
        int $windowDays,
        bool $usingOrders,
    ): string {
        $lines = ["# Sales and engagement, last {$windowDays} days", ''];

        $lines[] = $usingOrders
            ? 'Sales figures come from orders (cancelled ones excluded). Views and cart adds '
                .'come from recorded browsing events, because orders do not record them.'
            : '> Source: **recorded browsing and purchase events**, not completed orders — '
                .'there are too few orders in this store to draw on. "Purchases" below means '
                .'a purchase event was recorded, which is not the same as revenue.';
        $lines[] = '';

        $lines[] = '## Week on week';
        $lines[] = '';
        $unit = $usingOrders ? 'orders' : 'purchase events';
        $lines[] = $trend['change_percent'] === null
            ? sprintf(
                'Last 7 days: %d %s. The 7 days before: none, so there is no percentage '
                .'to report.',
                $trend['current'],
                $unit
            )
            : sprintf(
                'Last 7 days: %d %s, against %d in the 7 days before — %+.1f%%.',
                $trend['current'],
                $unit,
                $trend['previous'],
                $trend['change_percent']
            );

        if (isset($trend['revenue_current'])) {
            $lines[] = '';
            $lines[] = sprintf(
                'Revenue: %.2f against %.2f the week before.',
                $trend['revenue_current'],
                $trend['revenue_previous']
            );
        }
        $lines[] = '';

        $lines[] = '## Best sellers';
        $lines[] = '';
        if ($topSellers === []) {
            $lines[] = 'Nothing was bought in this window.';
        } else {
            $soldLabel = $usingOrders ? 'Units sold' : 'Purchase events';
            $lines[] = "| Product | {$soldLabel} | Revenue | Views | Cart adds | View to purchase |";
            $lines[] = '|---|---:|---:|---:|---:|---:|';
            foreach ($topSellers as $p) {
                $lines[] = sprintf(
                    '| %s (#%d) | %d | %s | %d | %d | %s |',
                    $p['name'], $p['product_id'], $p['purchases'],
                    isset($p['revenue']) ? number_format($p['revenue'], 2) : '—',
                    $p['views'], $p['cart_adds'],
                    $p['view_to_purchase'] === null ? '—' : $p['view_to_purchase'].'%'
                );
            }
        }
        $lines[] = '';

        $lines[] = '## Looked at, never bought';
        $lines[] = '';
        $lines[] = sprintf(
            'Products with at least %d views and no purchase in the window — '
            .'the shortlist where a description, price or photo is likely the obstacle.',
            self::MIN_VIEWS_TO_FLAG_NO_CONVERSION
        );
        $lines[] = '';
        if ($noConversion === []) {
            $lines[] = 'None.';
        } else {
            $lines[] = '| Product | Views | Cart adds |';
            $lines[] = '|---|---:|---:|';
            foreach ($noConversion as $p) {
                $lines[] = sprintf(
                    '| %s (#%d) | %d | %d |',
                    $p['name'], $p['product_id'], $p['views'], $p['cart_adds']
                );
            }
        }
        $lines[] = '';

        $lines[] = '## No interaction at all';
        $lines[] = '';
        $lines[] = sprintf(
            '%d active product(s) received no views, cart adds or purchases in the window.',
            count($untouched)
        );

        return implode("\n", $lines);
    }
}
