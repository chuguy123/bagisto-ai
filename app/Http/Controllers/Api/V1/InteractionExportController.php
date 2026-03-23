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
}
