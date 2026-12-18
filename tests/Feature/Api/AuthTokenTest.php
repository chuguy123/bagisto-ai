<?php

use Illuminate\Support\Facades\Hash;
use Webkul\Customer\Models\Customer;

it('creates a sanctum token with valid credentials', function () {
    $customer = Customer::factory()->create([
        'password' => Hash::make('secret123'),
    ]);

    $response = $this->postJson('/api/v1/auth/token', [
        'email' => $customer->email,
        'password' => 'secret123',
        'device_name' => 'test-device',
    ]);

    $response->assertOk()
        ->assertJsonStructure(['token', 'customer_id']);

    expect($response->json('customer_id'))->toBe($customer->id);
});

it('rejects invalid credentials', function () {
    Customer::factory()->create([
        'password' => Hash::make('secret123'),
    ]);

    $this->postJson('/api/v1/auth/token', [
        'email' => 'wrong@example.com',
        'password' => 'wrong',
        'device_name' => 'test',
    ])->assertStatus(401);
});

it('rejects inactive customer', function () {
    $customer = Customer::factory()->create([
        'password' => Hash::make('secret123'),
        'status' => 0,
    ]);

    $this->postJson('/api/v1/auth/token', [
        'email' => $customer->email,
        'password' => 'secret123',
        'device_name' => 'test',
    ])->assertStatus(401);
});

it('revokes the current token', function () {
    $customer = Customer::factory()->create();
    $token = $customer->createToken('test')->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer $token")
        ->postJson('/api/v1/auth/revoke');

    $response->assertOk()
        ->assertJson(['message' => 'Token revoked.']);

    // Verify the token is deleted from the database
    $this->assertDatabaseMissing('personal_access_tokens', [
        'tokenable_id' => $customer->id,
        'name' => 'test',
    ]);
});

it('rejects requests without token', function () {
    $this->getJson('/api/v1/behaviors')
        ->assertStatus(401);
});
