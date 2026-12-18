<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserBehavior;
use App\Services\RecommendationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class RecommendationController extends Controller
{
    public function __construct(
        private RecommendationService $recommendations
    ) {}

    /**
     * Get personalized recommendations for the authenticated customer.
     *
     * Calls LightFM microservice first, falls back to weight-based placeholder.
     */
    public function index(Request $request): JsonResponse
    {
        $limit = $request->integer('limit', 10);
        $customerId = $request->user()->id;

        // Try LightFM microservice
        $productIds = $this->recommendations->getForUser($customerId, $limit);
        $source = 'lightfm';

        // Fallback: weight-based placeholder
        if (empty($productIds)) {
            $productIds = $this->fallbackForUser($customerId, $limit);
            $source = 'placeholder';
        }

        return response()->json([
            'data' => $this->hydrateProducts($productIds),
            'source' => $source,
        ]);
    }

    /**
     * Get similar products for a given product.
     *
     * Calls LightFM microservice first, falls back to category-based placeholder.
     */
    public function similar(Request $request, int $productId): JsonResponse
    {
        $limit = $request->integer('limit', 8);

        // Try LightFM microservice
        $productIds = $this->recommendations->getSimilar($productId, $limit);
        $source = 'lightfm';

        // Fallback: category-based placeholder
        if (empty($productIds)) {
            $productIds = $this->fallbackSimilar($productId, $limit);
            $source = 'placeholder';
        }

        return response()->json([
            'data' => $this->hydrateProducts($productIds),
            'source' => $source,
        ]);
    }

    /**
     * Flush all recommendation caches after model retraining.
     * Called by the Python microservice via internal API.
     */
    public function flushCache(): JsonResponse
    {
        // Forget known cache keys using Cache facade (handles prefixing correctly)
        $deleted = 0;

        if (Cache::forget('recs:popular')) {
            $deleted++;
        }

        $customerIds = UserBehavior::distinct()->pluck('customer_id');
        foreach ($customerIds as $id) {
            if (Cache::forget("recs:user:{$id}")) {
                $deleted++;
            }
        }

        // Also flush similar product caches
        $productIds = UserBehavior::distinct()->whereNotNull('product_id')->pluck('product_id');
        foreach ($productIds as $id) {
            if (Cache::forget("recs:similar:{$id}")) {
                $deleted++;
            }
        }

        return response()->json(['status' => 'ok', 'deleted' => $deleted]);
    }

    /**
     * Hydrate product IDs into product data via product_flat.
     */
    private function hydrateProducts(array $productIds): \Illuminate\Support\Collection
    {
        if (empty($productIds)) {
            return collect();
        }

        return \DB::table('products')
            ->join('product_flat', 'products.id', '=', 'product_flat.product_id')
            ->whereIn('products.id', $productIds)
            ->where('product_flat.status', 1)
            ->select('products.id', 'products.sku', 'products.type', 'product_flat.name', 'product_flat.url_key')
            ->distinct()
            ->get();
    }

    /**
     * Fallback: top products by cumulative weight for this customer.
     */
    private function fallbackForUser(int $customerId, int $limit): array
    {
        $ids = UserBehavior::where('customer_id', $customerId)
            ->whereNotNull('product_id')
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(weight) as total_weight')
            ->orderByDesc('total_weight')
            ->limit($limit)
            ->pluck('product_id')
            ->all();

        // If no personal history, return globally popular
        if (empty($ids)) {
            return UserBehavior::whereNotNull('product_id')
                ->groupBy('product_id')
                ->selectRaw('product_id, SUM(weight) as total_weight')
                ->orderByDesc('total_weight')
                ->limit($limit)
                ->pluck('product_id')
                ->all();
        }

        return $ids;
    }

    /**
     * Fallback: products from the same categories.
     */
    private function fallbackSimilar(int $productId, int $limit): array
    {
        $categoryIds = \DB::table('product_categories')
            ->where('product_id', $productId)
            ->pluck('category_id');

        return \DB::table('product_categories')
            ->whereIn('category_id', $categoryIds)
            ->where('product_id', '!=', $productId)
            ->distinct()
            ->limit($limit)
            ->pluck('product_id')
            ->all();
    }
}
