<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Webkul\Customer\Models\Customer;

class AuthController extends Controller
{
    /**
     * Create a Sanctum token for a customer.
     */
    public function createToken(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
            'device_name' => 'required|string|max:255',
        ]);

        $customer = Customer::where('email', $request->email)
            ->where('status', 1)
            ->where('is_verified', 1)
            ->first();

        if (! $customer || ! Hash::check($request->password, $customer->password)) {
            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        $token = $customer->createToken($request->device_name)->plainTextToken;

        return response()->json([
            'token' => $token,
            'customer_id' => $customer->id,
        ]);
    }

    /**
     * Revoke the current access token.
     */
    public function revokeToken(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Token revoked.']);
    }
}
