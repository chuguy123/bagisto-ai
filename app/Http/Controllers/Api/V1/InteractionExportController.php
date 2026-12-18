<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Generator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedJsonResponse;

class InteractionExportController extends Controller
{
    /**
     * Rows emitted between output flushes. Keeps PHP's output buffer small
     * without making a syscall per row.
     */
    private const FLUSH_EVERY = 2000;

    /**
     * Export the aggregated user-item interaction matrix for LightFM training.
     *
     * Returns: {"data": [{customer_id, product_id, weight, last_interaction}, ...]}
     * Supports incremental export via ?since=.
     *
     * Streamed, not paginated: a paginated GROUP BY re-runs the full aggregation
     * for every page (O(P^2) in the number of pages), and materialising ~1M rows
     * as a collection before json_encode blows past the default memory_limit.
     * One unbuffered query + a generator keeps PHP memory flat at any dataset size.
     */
    public function index(Request $request): StreamedJsonResponse
    {
        $request->validate([
            'since' => 'nullable|date',
        ]);

        $query = $this->exportConnection()
            ->table('user_behaviors')
            ->whereNotNull('product_id')
            ->when($request->since, fn ($q) => $q->where('created_at', '>=', $request->since))
            ->groupBy('customer_id', 'product_id')
            ->selectRaw('customer_id, product_id, SUM(weight) as weight, MAX(created_at) as last_interaction')
            ->orderBy('customer_id');

        return $this->stream($this->streamInteractions($query));
    }

    /**
     * Export product metadata for LightFM item features.
     *
     * Returns: {"data": [{id, category_ids}, ...]}
     * Streamed for the same reasons as index().
     */
    public function products(): StreamedJsonResponse
    {
        // One ordered join instead of "collect all ids, then query categories by
        // whereIn": product rows arrive grouped by id, so the generator can fold
        // categories together as it goes. product_flat has a row per locale and
        // channel, hence the distinct().
        $query = $this->exportConnection()
            ->table('products')
            ->join('product_flat', 'products.id', '=', 'product_flat.product_id')
            ->leftJoin('product_categories', 'products.id', '=', 'product_categories.product_id')
            ->where('product_flat.status', 1)
            ->select('products.id', 'product_categories.category_id')
            ->distinct()
            ->orderBy('products.id');

        return $this->stream($this->streamProducts($query));
    }

    /**
     * @return Generator<int, array{customer_id: int, product_id: int, weight: float, last_interaction: string}>
     */
    private function streamInteractions(Builder $query): Generator
    {
        $emitted = 0;

        foreach ($query->cursor() as $row) {
            yield [
                'customer_id'      => (int) $row->customer_id,
                'product_id'       => (int) $row->product_id,
                'weight'           => (float) $row->weight,
                'last_interaction' => $row->last_interaction,
            ];

            if (++$emitted % self::FLUSH_EVERY === 0) {
                $this->flushOutput();
            }
        }
    }

    /**
     * @return Generator<int, array{id: int, category_ids: int[]}>
     */
    private function streamProducts(Builder $query): Generator
    {
        $currentId = null;
        $categoryIds = [];
        $emitted = 0;

        foreach ($query->cursor() as $row) {
            if ($currentId !== null && $row->id !== $currentId) {
                yield ['id' => (int) $currentId, 'category_ids' => $categoryIds];

                if (++$emitted % self::FLUSH_EVERY === 0) {
                    $this->flushOutput();
                }

                $categoryIds = [];
            }

            $currentId = $row->id;

            if ($row->category_id !== null) {
                $categoryIds[] = (int) $row->category_id;
            }
        }

        if ($currentId !== null) {
            yield ['id' => (int) $currentId, 'category_ids' => $categoryIds];
        }
    }

    /**
     * X-Accel-Buffering tells nginx not to hold the response in its FastCGI
     * buffers (and spill the overflow to temp files) before forwarding it.
     */
    private function stream(Generator $rows): StreamedJsonResponse
    {
        return response()->streamJson(['data' => $rows], 200, [
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Streaming only pays off if the bytes actually leave PHP as we go.
     */
    private function flushOutput(): void
    {
        if (ob_get_level() > 0) {
            ob_flush();
        }

        flush();
    }

    /**
     * Unbuffered connection when we are on MySQL, otherwise the default one —
     * cursor() alone does not stream, mysqlnd buffers the full result set unless
     * PDO::MYSQL_ATTR_USE_BUFFERED_QUERY is off.
     *
     * The second connection is skipped while a transaction is open on the default
     * one: it is a separate session and would not see the uncommitted writes.
     * That is what happens under DatabaseTransactions in tests, and it would
     * happen in any request that exports inside a transaction.
     */
    private function exportConnection(): ConnectionInterface
    {
        $default = config('database.default');
        $connection = DB::connection($default);

        $unbuffered = $connection->getDriverName() === 'mysql'
            && config('database.connections.mysql_unbuffered') !== null
            && $connection->transactionLevel() === 0;

        return $unbuffered ? DB::connection('mysql_unbuffered') : $connection;
    }
}
