<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// routes/api.php
use App\Http\Controllers\Api\ProductController;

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

