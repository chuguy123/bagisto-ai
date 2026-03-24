<?php

namespace Tests\Feature;

use App\Services\RecommendationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RecommendationServiceTest extends TestCase
{
    private RecommendationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.recommendations.url' => 'http://recommendations:8001']);
        $this->service = new RecommendationService();
        Cache::flush();
    }

    public function test_get_for_user_returns_product_ids(): void
    {
        Http::fake([
            'http://recommendations:8001/recommendations/1*' => Http::response([
                'product_ids' => [10, 20, 30],
                'source' => 'lightfm',
            ]),
        ]);

        $result = $this->service->getForUser(1, 3);

        $this->assertEquals([10, 20, 30], $result);
    }

    public function test_get_similar_returns_product_ids(): void
    {
        Http::fake([
            'http://recommendations:8001/similar/5*' => Http::response([
                'product_ids' => [6, 7, 8],
                'source' => 'lightfm',
            ]),
        ]);

        $result = $this->service->getSimilar(5, 3);

        $this->assertEquals([6, 7, 8], $result);
    }

    public function test_get_popular_returns_product_ids(): void
    {
        Http::fake([
            'http://recommendations:8001/popular*' => Http::response([
                'product_ids' => [1, 2, 3],
                'source' => 'popular',
            ]),
        ]);

        $result = $this->service->getPopular(3);

        $this->assertEquals([1, 2, 3], $result);
    }

    public function test_returns_empty_array_on_timeout(): void
    {
        Http::fake([
            'http://recommendations:8001/*' => Http::response([], 500),
        ]);

        $result = $this->service->getForUser(1, 3);

        $this->assertEquals([], $result);
    }

    public function test_caches_results(): void
    {
        Http::fake([
            'http://recommendations:8001/recommendations/1*' => Http::response([
                'product_ids' => [10, 20],
                'source' => 'lightfm',
            ]),
        ]);

        // First call — hits the service
        $this->service->getForUser(1, 2);
        // Second call — should use cache
        $result = $this->service->getForUser(1, 2);

        $this->assertEquals([10, 20], $result);
        // Only one request should have been made
        Http::assertSentCount(1);
    }

    public function test_returns_empty_on_connection_error(): void
    {
        Http::fake([
            'http://recommendations:8001/*' => function () {
                throw new \Illuminate\Http\Client\ConnectionException('Connection refused');
            },
        ]);

        $result = $this->service->getForUser(1, 3);

        $this->assertEquals([], $result);
    }
}
