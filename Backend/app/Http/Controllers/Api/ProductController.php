<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    //
    // app/Http/Controllers/Api/ProductController.php
    public function index()
    {
        return Product::with('variants')->where('is_active', 1)->paginate(12);
    }

    public function show(Product $product)
    {
        return $product->load('variants');
    }
}
