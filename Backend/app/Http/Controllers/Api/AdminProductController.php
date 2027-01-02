<?php

namespace App\Http\Controllers\Api;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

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
        // validate EVERYTHING before a single byte is written to disk
        $data = $request->validate($this->productRules('required') + [
            'quantity' => 'required|integer|min:0|max:100000',
        ]);
        $quantity = (int) $data['quantity'];
        unset($data['quantity'], $data['image']);

        $path = $this->storeImage($request);
        if ($path) {
            $data['image'] = $path;
        }

        try {
            $product = DB::transaction(function () use ($data, $quantity) {
                $product = Product::create($data);
                $variant = $product->variants()->create([
                    'colour'    => 'Default',
                    'price'     => $data['base_price'],
                    'stock_qty' => $quantity,
                ]);
                if ($quantity > 0) {
                    $this->log($variant, $quantity, 'restock');
                }
                return $product;
            });
        } catch (Throwable $e) {
            $this->deleteImage($path); // no orphan files
            throw $e;
        }

        return response()->json(['data' => $product->append('image_url')], 201);
    }

    public function update(Request $request, Product $product)
    {
        $data = $request->validate($this->productRules('sometimes'));
        unset($data['image']);

        $oldPath = $product->image;
        $path = $this->storeImage($request);
        if ($path) {
            $data['image'] = $path;
        }

        try {
            DB::transaction(function () use ($product, $data) {
                $oldPrice = $product->base_price;
                $product->update($data);

                // variants that followed the old price follow the new one
                if (isset($data['base_price'])) {
                    $product->variants()->where('price', $oldPrice)->update(['price' => $data['base_price']]);
                }
            });
        } catch (Throwable $e) {
            $this->deleteImage($path);
            throw $e;
        }

        // remove the old file only after the new path is safely saved
        if ($path) {
            $this->deleteImage($oldPath);
        }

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

    private function productRules(string $presence): array
    {
        return [
            'name'        => "$presence|required|string|max:150",
            'category_id' => "$presence|required|exists:categories,category_id",
            'base_price'  => "$presence|required|numeric|min:0.01|max:99.99",
            'description' => 'nullable|string|max:255',
            'is_active'   => 'sometimes|boolean',
            'image'       => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ];
    }

    private function storeImage(Request $request): ?string
    {
        if (!$request->hasFile('image')) {
            return null;
        }

        // store() picks a random filename: never trust the client's
        $path = $request->file('image')->store('products', 'public');
        abort_if($path === false, 500, 'Could not save the image.');

        return $path;
    }

    private function deleteImage(?string $path): void
    {
        if ($path && !Str::startsWith($path, ['http://', 'https://'])) {
            Storage::disk('public')->delete($path);
        }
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