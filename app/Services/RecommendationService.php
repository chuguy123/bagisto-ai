<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RecommendationService
{
    private string $baseUrl;

    public function __construct()
    {
        $this->baseUrl = rtrim(config('services.recommendations.url', 'http://recommendations:8001'), '/');
    }

    /**
     * Get personalized recommendations for a user.
     *
     * @return int[] Product IDs
     */
    public function getForUser(int $customerId, int $limit = 10): array
    {
        return $this->cachedFetch("recs:user:{$customerId}", "/recommendations/{$customerId}", $limit);
    }

    /**
     * Get similar products.
     *
     * @return int[] Product IDs
     */
    public function getSimilar(int $productId, int $limit = 8): array
    {
        return $this->cachedFetch("recs:similar:{$productId}", "/similar/{$productId}", $limit);
    }

    /**
     * Get popular products (no personalization).
     *
     * @return int[] Product IDs
     */
    public function getPopular(int $limit = 10): array
    {
        return $this->cachedFetch('recs:popular', '/popular', $limit);
    }

    /**
     * Fetch recommendations with caching. Never caches empty results
     * so transient failures don't stick for the full TTL.
     */
    private function cachedFetch(string $cacheKey, string $path, int $limit): array
    {
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }

        $result = $this->fetchRecommendations($path, $limit);

        if (!empty($result)) {
            Cache::put($cacheKey, $result, 3600);
        }

        return $result;
    }

    /**
     * Call the Python microservice and return product IDs.
     *
     * @return int[]
     */
    private function fetchRecommendations(string $path, int $limit): array
    {
        try {
            $response = Http::timeout(3)
                ->get("{$this->baseUrl}{$path}", ['limit' => $limit]);

            if ($response->successful()) {
                return $response->json('product_ids', []);
            }

            Log::warning("Recommendations service returned {$response->status()}", [
                'path' => $path,
                'body' => $response->body(),
            ]);
        } catch (\Exception $e) {
            Log::warning('Recommendations service unavailable', [
                'path' => $path,
                'error' => $e->getMessage(),
            ]);
        }

        return [];
    }
}
