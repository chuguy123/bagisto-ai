<?php

use App\Models\UserBehavior;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Webkul\Customer\Models\Customer;

function findActiveProduct(): ?object
{
    return DB::table('product_flat')->where('status', 1)->first();
}

it('records a product_view behavior', function () {
    Queue::fake();

    $customer = Customer::factory()->create();
    Sanctum::actingAs($customer);

    $product = findActiveProduct();

    if (! $product) {
        $this->markTestSkipped('No products available in test database.');
    }

    $response = $this->postJson('/api/v1/behaviors', [
        'event_type' => 'product_view',
        'product_id' => $product->product_id,
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('data.event_type', 'product_view')
        ->assertJsonPath('data.weight', '1.0');

    $this->assertDatabaseHas('user_behaviors', [
        'customer_id' => $customer->id,
        'product_id' => $product->product_id,
        'event_type' => 'product_view',
    ]);
});

it('records a search behavior without product_id', function () {
    $customer = Customer::factory()->create();
    Sanctum::actingAs($customer);

    $response = $this->postJson('/api/v1/behaviors', [
        'event_type' => 'search',
        'metadata' => ['term' => 'кроссовки'],
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('data.event_type', 'search')
        ->assertJsonPath('data.weight', '0.5');

    $this->assertDatabaseHas('user_behaviors', [
        'customer_id' => $customer->id,
        'product_id' => null,
        'event_type' => 'search',
    ]);
});

it('rejects invalid event_type', function () {
    $customer = Customer::factory()->create();
    Sanctum::actingAs($customer);

    $this->postJson('/api/v1/behaviors', [
        'event_type' => 'invalid_event',
        'product_id' => 1,
    ])->assertStatus(422)
        ->assertJsonValidationErrors('event_type');
});

it('rejects unauthenticated request', function () {
    $this->postJson('/api/v1/behaviors', [
        'event_type' => 'product_view',
        'product_id' => 1,
    ])->assertStatus(401);
});

it('lists behaviors for authenticated customer only', function () {
    $customer1 = Customer::factory()->create();
    $customer2 = Customer::factory()->create();

    UserBehavior::record($customer1->id, \App\Enums\BehaviorEventType::Search, metadata: ['term' => 'test']);
    UserBehavior::record($customer2->id, \App\Enums\BehaviorEventType::Search, metadata: ['term' => 'other']);

    Sanctum::actingAs($customer1);

    $response = $this->getJson('/api/v1/behaviors');

    $response->assertOk();

    $data = $response->json('data');
    foreach ($data as $item) {
        expect($item['customer_id'])->toBe($customer1->id);
    }
});
