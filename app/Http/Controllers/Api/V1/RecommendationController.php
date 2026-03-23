<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserBehavior;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RecommendationController extends Controller
{
    /**
     * Get personalized recommendations for the authenticated customer.
     *
     * Placeholder: returns top-weighted products from behavior history.
     * Task 6 will replace this with LightFM microservice call.
     */
    public function index(Request $request): JsonResponse
    {
        $limit = $request->integer('limit', 10);
        $customerId = $request->user()->id;

        // Get top products by cumulative weight for this customer
        $productIds = UserBehavior::where('customer_id', $customerId)
            ->whereNotNull('product_id')
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(weight) as total_weight')
            ->orderByDesc('total_weight')
            ->limit($limit)
            ->pluck('product_id');

        // Fallback: globally popular products
        if ($productIds->isEmpty()) {
            $productIds = UserBehavior::whereNotNull('product_id')
                ->groupBy('product_id')
                ->selectRaw('product_id, SUM(weight) as total_weight')
                ->orderByDesc('total_weight')
                ->limit($limit)
                ->pluck('product_id');
        }

        // Filter to active products and return lightweight data via product_flat
        $products = \DB::table('products')
            ->join('product_flat', 'products.id', '=', 'product_flat.product_id')
            ->whereIn('products.id', $productIds)
            ->where('product_flat.status', 1)
            ->select('products.id', 'products.sku', 'products.type', 'product_flat.name', 'product_flat.url_key')
            ->distinct()
            ->get();

        return response()->json([
            'data' => $products,
            'source' => 'placeholder',
        ]);
    }

    /**
     * Get similar products for a given product.
     *
     * Placeholder: returns products from the same categories.
     * Task 6 will replace with LightFM item-to-item similarity.
     */
    public function similar(Request $request, int $productId): JsonResponse
    {
        $limit = $request->integer('limit', 8);

        $categoryIds = \DB::table('product_categories')
            ->where('product_id', $productId)
            ->pluck('category_id');

        $similarIds = \DB::table('product_categories')
            ->whereIn('category_id', $categoryIds)
            ->where('product_id', '!=', $productId)
            ->distinct()
            ->limit($limit)
            ->pluck('product_id');

        $products = \DB::table('products')
            ->join('product_flat', 'products.id', '=', 'product_flat.product_id')
            ->whereIn('products.id', $similarIds)
            ->where('product_flat.status', 1)
            ->select('products.id', 'products.sku', 'products.type', 'product_flat.name', 'product_flat.url_key')
            ->distinct()
            ->get();

        return response()->json([
            'data' => $products,
            'source' => 'placeholder',
        ]);
    }
}
