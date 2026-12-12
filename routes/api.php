<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ReferralController;
use App\Http\Controllers\Api\RewardController as ApiRewardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — v1
|--------------------------------------------------------------------------
|
| All endpoints are versioned under /api/v1.
| Authenticated routes use Sanctum token auth (Bearer token).
|
*/

Route::prefix('v1')->group(function () {

    // ─── Public (no auth) ──────────────────────────────────────────────────
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);

    Route::get('/catalog/categories', [CatalogController::class, 'categories']);
    Route::get('/catalog/brands', [CatalogController::class, 'brands']);
    Route::get('/products', [ProductController::class, 'index']);
    Route::get('/products/{id}', [ProductController::class, 'show']);

    // ─── Authenticated (Sanctum token) ─────────────────────────────────────
    Route::middleware('auth:sanctum')->group(function () {

        // Auth
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::delete('/auth/logout', [AuthController::class, 'logout']);

        // Cart
        Route::get('/cart', [CartController::class, 'index']);
        Route::post('/cart', [CartController::class, 'store']);
        Route::patch('/cart/{itemId}', [CartController::class, 'update']);
        Route::delete('/cart/{itemId}', [CartController::class, 'destroy']);

        // Checkout
        Route::post('/checkout', [CheckoutController::class, 'store']);

        // Orders
        Route::get('/orders', [OrderController::class, 'index']);
        Route::get('/orders/{id}', [OrderController::class, 'show']);

        // Referral
        Route::get('/referral', [ReferralController::class, 'index']);

        // Rewards (user's own reward history)
        Route::get('/rewards', [ApiRewardController::class, 'index']);
        Route::get('/rewards/summary', [ApiRewardController::class, 'summary']);

        // Profile
        Route::get('/profile', [ProfileController::class, 'index']);
        Route::patch('/profile', [ProfileController::class, 'update']);
        Route::delete('/profile', [ProfileController::class, 'destroy']);
    });
});
