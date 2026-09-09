<?php

use App\Enums\BehaviorEventType;
use App\Models\UserBehavior;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Webkul\Customer\Models\Customer;

/**
 * The controller asks the LightFM microservice first and falls back to
 * weight-based placeholders when it has nothing to say. These tests used to let
 * that call go out for real, so they passed only while the service was down: with
 * the stack running it answered with its own product ids and every assertion about
 * the fallback failed. Each test now states which of the two paths it exercises.
 */
beforeEach(function () {
    Http::preventStrayRequests();
});

function fakeModelUnavailable(): void
{
    Http::fake(['*' => Http::response(status: 503)]);
}

function fakeModelReturns(array $productIds): void
{
    Http::fake(['*' => Http::response(['product_ids' => $productIds, 'source' => 'lightfm'])]);
}

function anyPublishedProductId(): int
{
    $product = DB::table('product_flat')->where('status', 1)->first();

    if (! $product) {
        test()->markTestSkipped('No products available in test database.');
    }

    return $product->product_id;
}

it('serves model recommendations when the microservice answers', function () {
    $productId = anyPublishedProductId();
    fakeModelReturns([$productId]);

    Sanctum::actingAs(Customer::factory()->create());

    $response = $this->getJson('/api/v1/recommendations');

    $response->assertOk()->assertJsonPath('source', 'lightfm');
    expect(collect($response->json('data'))->pluck('id')->all())->toContain($productId);
});

it('falls back to behaviour weights when the model returns nothing', function () {
    $customer = Customer::factory()->create();
    $productId = anyPublishedProductId();
    fakeModelUnavailable();

    UserBehavior::record($customer->id, BehaviorEventType::ProductView, $productId);
    UserBehavior::record($customer->id, BehaviorEventType::CartAdd, $productId);

    Sanctum::actingAs($customer);

    $response = $this->getJson('/api/v1/recommendations');

    $response->assertOk()
        ->assertJsonStructure(['data', 'source'])
        ->assertJsonPath('source', 'placeholder');

    expect(collect($response->json('data'))->pluck('id')->all())->toContain($productId);
});

it('returns fallback recommendations for new customer', function () {
    fakeModelUnavailable();

    Sanctum::actingAs(Customer::factory()->create());

    $this->getJson('/api/v1/recommendations')
        ->assertOk()
        ->assertJsonPath('source', 'placeholder');
});

it('requires authentication', function () {
    $this->getJson('/api/v1/recommendations')
        ->assertStatus(401);
});
