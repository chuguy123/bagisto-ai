<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserBehavior;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InteractionExportController extends Controller
{
    /**
     * Export aggregated user-item interaction matrix for LightFM training.
     *
     * Returns: [{customer_id, product_id, weight}, ...]
     * Supports incremental export via ?since= parameter.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'since' => 'nullable|date',
            'per_page' => 'nullable|integer|min:1|max:5000',
        ]);

        $interactions = UserBehavior::whereNotNull('product_id')
            ->groupBy('customer_id', 'product_id')
            ->selectRaw('customer_id, product_id, SUM(weight) as weight, MAX(created_at) as last_interaction')
            ->when($request->since, fn ($q) => $q->where('created_at', '>=', $request->since))
            ->orderBy('customer_id')
            ->paginate($request->integer('per_page', 1000));

        return response()->json($interactions);
    }

    /**
     * Export product metadata for LightFM item features.
     *
     * Returns: [{id, category_ids}, ...]
     */
    public function products(Request $request): JsonResponse
    {
        $request->validate([
            'per_page' => 'nullable|integer|min:1|max:5000',
        ]);

        $products = \DB::table('products')
            ->join('product_flat', 'products.id', '=', 'product_flat.product_id')
            ->where('product_flat.status', 1)
            ->select('products.id')
            ->distinct()
            ->paginate($request->integer('per_page', 5000));

        // Attach category IDs
        $productIds = collect($products->items())->pluck('id');
        $categories = \DB::table('product_categories')
            ->whereIn('product_id', $productIds)
            ->get()
            ->groupBy('product_id');

        $data = collect($products->items())->map(fn ($p) => [
            'id' => $p->id,
            'category_ids' => $categories->get($p->id, collect())->pluck('category_id')->values()->all(),
        ]);

        return response()->json([
            'data' => $data->values(),
            'current_page' => $products->currentPage(),
            'per_page' => $products->perPage(),
            'total' => $products->total(),
            'last_page' => $products->lastPage(),
        ]);
    }
}
