<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AiReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read access to analysis reports.
 *
 * Behind the internal API key rather than customer Sanctum tokens: these are the
 * shop's sales figures and margins, and any registered customer holds a Sanctum
 * token. The admin dashboard (Task 8) reads the same tables directly.
 */
class AiReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'type' => 'nullable|string|in:product_quality,price_anomaly,sales_trends,summary',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $reports = AiReport::query()
            ->with('run:id,type,status,cost_usd,items_total,items_processed,items_from_cache,stop_reason,finished_at')
            ->when($request->type, fn ($q, $type) => $q->where('type', $type))
            ->latest('id')
            ->paginate($request->integer('per_page', 20));

        return response()->json($reports);
    }

    public function show(int $id): JsonResponse
    {
        $report = AiReport::with('run')->find($id);

        if (! $report) {
            return response()->json(['message' => 'Report not found.'], 404);
        }

        $run = $report->run;

        return response()->json([
            'id' => $report->id,
            'type' => $report->type,
            'title' => $report->title,
            'body_markdown' => $report->body_markdown,
            'data' => $report->data,
            'created_at' => $report->created_at,
            'run' => $run ? [
                'id' => $run->id,
                'status' => $run->status,
                'cost_usd' => $run->cost_usd,
                'items_total' => $run->items_total,
                'items_processed' => $run->items_processed,
                'items_from_cache' => $run->items_from_cache,
                // Spelled out rather than left for the caller to derive: a
                // partial run read as a complete one is the failure this whole
                // pipeline is built to avoid.
                'items_not_reached' => $run->itemsSkipped(),
                'is_partial' => $run->itemsSkipped() > 0,
                'stop_reason' => $run->stop_reason,
            ] : null,
        ]);
    }
}
