<?php
namespace App\Http\Controllers\Api;

use App\Models\Product;
use App\Http\Resources\ProductResource;
use Illuminate\Http\Request;

class ProductController 
{
    public function index(Request $request)
    {
        $products = Product::with('category')
            ->withSum('variants as stock', 'stock_qty')
            ->where('is_active', true)
            ->when($request->category, fn ($q, $c) => $q->where('category_id', $c))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) =>
                $w->where('name', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%")))
            ->orderByDesc('created_at')
            ->get();

        return ProductResource::collection($products);
    }

    public function show(Product $product)
    {
        abort_unless($product->is_active, 404);
        $product->load('category', 'variants')->loadSum('variants as stock', 'stock_qty');
        return new ProductResource($product);
    }
}
