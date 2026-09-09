<?php

use App\Http\Controllers\Api\V1\AiReportController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BehaviorController;
use App\Http\Controllers\Api\V1\InteractionExportController;
use App\Http\Controllers\Api\V1\RecommendationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Custom API Routes (prefix: /api/v1)
|--------------------------------------------------------------------------
*/

// Public — token generation
Route::post('auth/token', [AuthController::class, 'createToken']);

// Authenticated customer routes (Sanctum)
Route::middleware('auth:sanctum')->group(function () {
    Route::post('auth/revoke', [AuthController::class, 'revokeToken']);

    Route::get('behaviors', [BehaviorController::class, 'index']);
    Route::post('behaviors', [BehaviorController::class, 'store']);

    Route::get('recommendations', [RecommendationController::class, 'index']);
    Route::get('recommendations/similar/{productId}', [RecommendationController::class, 'similar']);
});

// Internal routes — for Python microservice (Task 6)
Route::middleware('internal.api')->group(function () {
    Route::get('internal/interactions', [InteractionExportController::class, 'index']);
    Route::get('internal/products', [InteractionExportController::class, 'products']);
    Route::post('internal/cache/flush-recommendations', [RecommendationController::class, 'flushCache']);

    // Analysis reports (Task 7). Behind the internal key, not customer Sanctum
    // tokens: these carry the shop's sales figures, and every registered
    // customer holds a Sanctum token.
    Route::get('internal/ai/reports', [AiReportController::class, 'index']);
    Route::get('internal/ai/reports/{id}', [AiReportController::class, 'show']);
});
