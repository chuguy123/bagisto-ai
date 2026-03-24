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
        return Cache::remember(
            "recs:user:{$customerId}",
            3600,
            fn () => $this->fetchRecommendations("/recommendations/{$customerId}", $limit)
        );
    }

    /**
     * Get similar products.
     *
     * @return int[] Product IDs
     */
    public function getSimilar(int $productId, int $limit = 8): array
    {
        return Cache::remember(
            "recs:similar:{$productId}",
            3600,
            fn () => $this->fetchRecommendations("/similar/{$productId}", $limit)
        );
    }

    /**
     * Get popular products (no personalization).
     *
     * @return int[] Product IDs
     */
    public function getPopular(int $limit = 10): array
    {
        return Cache::remember(
            'recs:popular',
            3600,
            fn () => $this->fetchRecommendations('/popular', $limit)
        );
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
