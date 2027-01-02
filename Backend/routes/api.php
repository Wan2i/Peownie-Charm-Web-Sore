<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use App\Models\Category;
use App\Http\Controllers\Api\AuthController;
// routes/api.php
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\CartController;

use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\OrderController;

//admin
use App\Http\Controllers\Api\AdminProductController;
use App\Http\Controllers\Api\AdminOrderController;

/**Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
**/
Route::get('categories', fn() => response()->json(['data' =>
        Category::orderBy('name')->get()->map(fn ($c) => [
            'category_id' => $c->category_id, 'name' => $c->name, 'slug' => Str::slug($c->name),
        ]),
    ])
);

//try add product API
Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{product}', [ProductController::class, 'show']);

//try ping connection between FE and BE
Route::get('/ping',fn() => response()->json(['message' => 'PingPong!']));

//authentication routes, throttle to prevent brute force attacks
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

Route::middleware(['auth.token'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    //use later for admin function access like put delete add etc.
    Route::middleware(['role:admin'])->group(function () {
        // admin routes live in the /admin group below
    });

    Route::get('/orders', [OrderController::class, 'index']);
});

Route::middleware(['auth.token:optional'])->group(function () {
    //cart routes
    Route::get('/cart', [CartController::class, 'show']);
    Route::post('/cart/items', [CartController::class, 'add']);
    Route::patch('/cart/items/{variantId}', [CartController::class, 'update']);
    Route::delete('/cart/items/{variantId}', [CartController::class, 'remove']);

    //checkout routes
    Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/orders/{order}', [OrderController::class, 'show']);

    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel']);
});

//ToyyibPay callback route. No auth, because ToyyibPay can't know our API token.
Route::post('/payments/toyyibpay/callback', [PaymentController::class, 'toyyibpayCallback']);

//Admin
Route::middleware(['auth.token', 'role:admin'])->prefix('admin')->group(function () {
    Route::get('/ping', fn () => response()->json(['message' => 'hello admin']));
    
    Route::get('/products', [AdminProductController::class, 'index']);
    Route::post('/products', [AdminProductController::class, 'store']);
    Route::post('/products/{product}', [AdminProductController::class, 'update']);   // POST so image upload works
    Route::post('/products/{product}/variants', [AdminProductController::class, 'storeVariant']);
    
    Route::patch('/variants/{variant}', [AdminProductController::class, 'updateVariant']);
    Route::post('/variants/{variant}/stock', [AdminProductController::class, 'adjustStock']);

    Route::get('/orders', [AdminOrderController::class, 'index']);
    Route::get('/orders/{order}', [AdminOrderController::class, 'show']);
    Route::post('/orders/{order}/ship', [AdminOrderController::class, 'ship']);
    Route::post('/orders/{order}/deliver', [AdminOrderController::class, 'deliver']);
    Route::post('/orders/{order}/cancel', [AdminOrderController::class, 'cancel']);
    Route::post('/orders/{order}/refunded', [AdminOrderController::class, 'refunded']);
});