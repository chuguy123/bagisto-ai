<?php

namespace App\Services\Ai\Analysis;

use App\Enums\AiAnalysisType;
use App\Enums\AiStopReason;
use App\Exceptions\Ai\BudgetExhausted;
use App\Models\AiAnalysisRun;
use App\Models\AiProductInsight;
use App\Services\Ai\MeteredAnalyst;
use App\Services\Contracts\AiAnalystInterface;
use Illuminate\Support\Facades\DB;

/**
 * Grades product copy across the catalogue, one run at a time.
 */
class ProductQualityAnalyzer
{
    public function __construct(private readonly AiAnalystInterface $analyst) {}

    /**
     * @param  array{limit?: int, category_id?: int, product_ids?: list<int>}  $scope
     */
    public function run(array $scope = [], ?float $budgetUsd = null): AiAnalysisRun
    {
        $products = $this->fetchProducts($scope);

        $run = AiAnalysisRun::start(
            AiAnalysisType::ProductQuality,
            scope: $scope,
            budgetUsd: $budgetUsd,
            itemsTotal: count($products),
        );

        // Duplication is measured against the WHOLE catalogue, not just the
        // slice being analysed: copy shared with products outside the scope is
        // still copy shared with the catalogue.
        $duplication = new CopyDuplication($this->fetchCatalogueCopy());

        $metered = new MeteredAnalyst($this->analyst, $run);
        $stopReason = null;

        foreach ($products as $product) {
            $hash = AiProductInsight::hashContent(
                $product->name,
                $product->short_description,
                $product->description
            );

            if (AiProductInsight::cachedFor((int) $product->product_id, $hash)) {
                $run->increment('items_from_cache');

                continue;
            }

            try {
                $result = $metered->complete(ProductCopyRubric::requestFor([
                    'name' => $product->name,
                    'short_description' => $product->short_description,
                    'description' => $product->description,
                    'category' => $product->category_name,
                ]));
            } catch (BudgetExhausted) {
                $stopReason = AiStopReason::BudgetExhausted;
                break;
            }

            $this->store($run, (int) $product->product_id, $hash, $result, $duplication);
            $run->increment('items_processed');
        }

        $run->refresh();
        $run->update(['model' => config('ai.model')]);
        $run->finish($stopReason);

        return $run->refresh();
    }

    private function store(
        AiAnalysisRun $run,
        int $productId,
        string $hash,
        \App\Services\Ai\AiResult $result,
        CopyDuplication $duplication,
    ): void {
        $data = $result->data ?? [];

        $issues = $data['issues'] ?? [];

        // The duplication finding is ours, not the model's, so it is added here
        // rather than hoped for in the reply.
        $duplicates = $duplication->exactDuplicatesOf($productId);
        if ($duplicates !== []) {
            $issues[] = sprintf(
                'Description is identical to %d other product(s): %s',
                count($duplicates),
                implode(', ', array_slice($duplicates, 0, 5))
            );
        }

        AiProductInsight::create([
            'run_id' => $run->id,
            'product_id' => $productId,
            'content_hash' => $hash,
            'scores' => [
                'informativeness' => $data['informativeness'] ?? null,
                'completeness' => $data['completeness'] ?? null,
                'clarity' => $data['clarity'] ?? null,
                'uniqueness' => $duplication->uniquenessScore($productId),
                'shared_copy_ratio' => $duplication->sharedRatio($productId),
            ],
            'issues' => $issues,
            'suggestion' => $data['suggestion'] ?? null,
            'model' => $result->model,
            'prompt_tokens' => $result->promptTokens,
            'completion_tokens' => $result->completionTokens,
            'cost_usd' => $result->costUsd ?? 0,
        ]);
    }

    /**
     * @param  array{limit?: int, category_id?: int, product_ids?: list<int>}  $scope
     * @return list<object>
     */
    private function fetchProducts(array $scope): array
    {
        $query = DB::table('product_flat')
            ->join('products', 'products.id', '=', 'product_flat.product_id')
            ->leftJoin('product_categories', 'products.id', '=', 'product_categories.product_id')
            ->leftJoin('category_translations', function ($join) {
                $join->on('category_translations.category_id', '=', 'product_categories.category_id')
                    ->where('category_translations.locale', '=', 'en');
            })
            ->where('product_flat.status', 1)
            ->select(
                'product_flat.product_id',
                'product_flat.name',
                'product_flat.short_description',
                'product_flat.description',
                // One row per product, whatever its category count. Products sit
                // in both a leaf and its parent category, so grouping by the
                // category name too would return each product twice: the second
                // pass would hit the cache written by the first and be counted as
                // a reuse, inflating items_total and hiding the duplication.
                DB::raw('MIN(category_translations.name) as category_name'),
            )
            ->groupBy(
                'product_flat.product_id',
                'product_flat.name',
                'product_flat.short_description',
                'product_flat.description',
            )
            ->orderBy('product_flat.product_id');

        if (isset($scope['category_id'])) {
            $query->where('product_categories.category_id', $scope['category_id']);
        }

        if (isset($scope['product_ids'])) {
            $query->whereIn('product_flat.product_id', $scope['product_ids']);
        }

        if (isset($scope['limit'])) {
            $query->limit($scope['limit']);
        }

        return $query->get()->all();
    }

    /**
     * @return array<int, array{name: ?string, short_description: ?string, description: ?string}>
     */
    private function fetchCatalogueCopy(): array
    {
        return DB::table('product_flat')
            ->where('status', 1)
            ->select('product_id', 'name', 'short_description', 'description')
            ->get()
            ->keyBy('product_id')
            ->map(fn ($row) => [
                'name' => $row->name,
                'short_description' => $row->short_description,
                'description' => $row->description,
            ])
            ->all();
    }
}
