<?php

use App\Enums\BehaviorEventType;
use App\Models\UserBehavior;
use Illuminate\Support\Facades\DB;
use Webkul\Customer\Models\Customer;

it('exports aggregated interactions with valid internal key', function () {
    config(['services.internal_api.key' => 'test-internal-key']);

    $customer = Customer::factory()->create();

    $product = DB::table('product_flat')->where('status', 1)->first();

    if (! $product) {
        $this->markTestSkipped('No products available in test database.');
    }

    // Create multiple behaviors for the same product to test aggregation
    UserBehavior::record($customer->id, BehaviorEventType::ProductView, $product->product_id);
    UserBehavior::record($customer->id, BehaviorEventType::CartAdd, $product->product_id);

    $response = $this->withHeader('Authorization', 'Bearer test-internal-key')
        ->getJson('/api/v1/internal/interactions');

    $response->assertOk()
        ->assertJsonStructure(['data']);

    $interaction = collect($response->json('data'))->first(
        fn ($item) => $item['customer_id'] == $customer->id && $item['product_id'] == $product->product_id
    );

    expect($interaction)->not->toBeNull();
    // weight should be aggregated: 1.0 (view) + 3.0 (cart_add) = 4.0
    expect((float) $interaction['weight'])->toBe(4.0);
});

it('filters by since parameter', function () {
    config(['services.internal_api.key' => 'test-internal-key']);

    $customer = Customer::factory()->create();

    $product = DB::table('product_flat')->where('status', 1)->first();

    if (! $product) {
        $this->markTestSkipped('No products available in test database.');
    }

    UserBehavior::record($customer->id, BehaviorEventType::ProductView, $product->product_id);

    // Request interactions since tomorrow — should return nothing for this customer
    $tomorrow = now()->addDay()->toDateString();

    $response = $this->withHeader('Authorization', 'Bearer test-internal-key')
        ->getJson("/api/v1/internal/interactions?since=$tomorrow");

    $response->assertOk();

    $myInteraction = collect($response->json('data'))->first(
        fn ($item) => $item['customer_id'] == $customer->id
    );
    expect($myInteraction)->toBeNull();
});

it('rejects request without internal api key', function () {
    $this->getJson('/api/v1/internal/interactions')
        ->assertStatus(401);
});

it('rejects request with wrong api key', function () {
    config(['services.internal_api.key' => 'correct-key']);

    $this->withHeader('Authorization', 'Bearer wrong-key')
        ->getJson('/api/v1/internal/interactions')
        ->assertStatus(401);
});
