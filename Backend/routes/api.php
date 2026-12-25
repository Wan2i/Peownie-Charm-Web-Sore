<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
// routes/api.php
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\CartController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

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
        Route::get('/ping', fn() => response()->json(['message' => 'Admin PingPong!']));
    });
});

Route::middleware(['auth.token:optional'])->group(function () {
    Route::get('/cart', [CartController::class, 'show']);
    Route::post('/cart/items', [CartController::class, 'add']);
    Route::patch('/cart/items/{variantId}', [CartController::class, 'update']);
    Route::delete('/cart/items/{variantId}', [CartController::class, 'remove']);
});