<?php

use App\Enums\BehaviorEventType;
use App\Models\UserBehavior;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Webkul\Customer\Models\Customer;

it('returns recommendations for customer with behavior history', function () {
    $customer = Customer::factory()->create();

    $product = DB::table('product_flat')->where('status', 1)->first();

    if (! $product) {
        $this->markTestSkipped('No products available in test database.');
    }

    UserBehavior::record($customer->id, BehaviorEventType::ProductView, $product->product_id);
    UserBehavior::record($customer->id, BehaviorEventType::CartAdd, $product->product_id);

    Sanctum::actingAs($customer);

    $response = $this->getJson('/api/v1/recommendations');

    $response->assertOk()
        ->assertJsonStructure(['data', 'source']);

    $ids = collect($response->json('data'))->pluck('id')->toArray();
    expect($ids)->toContain($product->product_id);
});

it('returns fallback recommendations for new customer', function () {
    $customer = Customer::factory()->create();
    Sanctum::actingAs($customer);

    $response = $this->getJson('/api/v1/recommendations');

    $response->assertOk()
        ->assertJsonPath('source', 'placeholder');
});

it('requires authentication', function () {
    $this->getJson('/api/v1/recommendations')
        ->assertStatus(401);
});
