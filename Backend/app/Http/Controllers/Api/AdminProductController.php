<?php

namespace App\Http\Controllers\Api;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminProductController
{
    public function index()
    {
        // includes hidden products, unlike the shop list
        $products = Product::with('category', 'variants')->orderByDesc('product_id')->get();

        return response()->json(['data' => $products->map->append('image_url')]);
    }

    public function store(Request $request)
    {
        $product = Product::create($this->productData($request, 'required'));

        return response()->json(['data' => $product->append('image_url')], 201);
    }

    public function update(Request $request, Product $product)
    {
        $product->update($this->productData($request, 'sometimes'));

        return response()->json(['data' => $product->append('image_url')]);
    }

    public function storeVariant(Request $request, Product $product)
    {
        $data = $request->validate([
            'colour'          => 'required|string|max:100',
            'price'           => 'required|numeric|min:0.01|max:99.99',
            'stock_qty'       => 'required|integer|min:0|max:100000',
            'stock_threshold' => 'sometimes|integer|min:0|max:100000',
        ]);

        $variant = DB::transaction(function () use ($product, $data) {
            $variant = $product->variants()->create($data);
            if ($variant->stock_qty > 0) {
                $this->log($variant, $variant->stock_qty, 'restock');
            }
            return $variant;
        });

        return response()->json(['data' => $variant->fresh()], 201);
    }

    public function updateVariant(Request $request, ProductVariant $variant)
    {
        // stock_qty is left out on purpose: use adjustStock so every change is logged
        $variant->update($request->validate([
            'colour'          => 'sometimes|required|string|max:100',
            'price'           => 'sometimes|required|numeric|min:0.01|max:99.99',
            'stock_threshold' => 'sometimes|required|integer|min:0|max:100000',
        ]));

        return response()->json(['data' => $variant]);
    }

    public function adjustStock(Request $request, ProductVariant $variant)
    {
        $change = (int) $request->validate([
            'change' => 'required|integer|not_in:0|between:-100000,100000',
        ])['change'];

        return DB::transaction(function () use ($variant, $change) {
            $locked = ProductVariant::lockForUpdate()->findOrFail($variant->productvariant_id);

            if ($locked->stock_qty + $change < 0) {
                return response()->json(['message' => "Only {$locked->stock_qty} in stock."], 422);
            }

            $locked->increment('stock_qty', $change);
            $this->log($locked, $change, $change > 0 ? 'restock' : 'correction');

            return response()->json(['data' => $locked]);
        });
    }

    private function productData(Request $request, string $presence): array
    {
        $data = $request->validate([
            'name'        => "$presence|required|string|max:150",
            'category_id' => "$presence|required|exists:categories,category_id",
            'base_price'  => "$presence|required|numeric|min:0.01|max:99.99",
            'description' => 'nullable|string|max:255',
            'is_active'   => 'sometimes|boolean',
            'image'       => 'nullable|image|max:2048',
        ]);

        unset($data['image']);
        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('products', 'public');
        }

        return $data;
    }

    private function log(ProductVariant $variant, int $change, string $reason): void
    {
        InventoryMovement::create([
            'variant_id' => $variant->productvariant_id,
            'change_qty' => $change,
            'reason'     => $reason,
        ]);
    }
}