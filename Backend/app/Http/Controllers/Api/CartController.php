<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Cart;
use App\Models\ProductVariant;

class CartController extends Controller
{
    private const MAX_QUANTITY = 10;

    public function show(Request $request){
        return $this->payload($this->cart($request));
    }

    public function add(Request $request){
        $data = $request->validate([
            'variant_id' => 'required|integer|exists:product_variants,productvariant_id',
            'quantity'   => 'required|integer|min:1|max:' . self::MAX_QUANTITY,
        ]);

        $cart    = $this->cart($request);
        $variant = ProductVariant::with('product')->findOrFail($data['variant_id']);
        abort_unless($variant->product && $variant->product->is_active, 404);

        $line   = $cart->items()->where('productvariant_id', $variant->productvariant_id)->first();
        $newQty = ($line->quantity ?? 0) + $data['quantity'];

        if ($error = $this->quantityError($newQty, $variant)) {
            return response()->json(['message' => $error], 422);
        }

        if($line){
            $line->update(['quantity' => $newQty, 'unit_price' => $variant->price]);
        } else{
            $cart->items()->create([
                'productvariant_id' => $variant->productvariant_id,
                'quantity'          => $newQty,
                'unit_price'        => $variant->price,
            ]);
        }

        return $this->payload($cart);
    }

    public function update(Request $request, int $variantId){
        $data = $request->validate(['quantity' => 'required|integer|min:1|max:' . self::MAX_QUANTITY]);

        $cart    = $this->cart($request);
        $line    = $cart->items()->where('productvariant_id', $variantId)->firstOrFail();
        $variant = ProductVariant::findOrFail($variantId);

        if ($error = $this->quantityError($data['quantity'], $variant)) {
            return response()->json(['message' => $error], 422);
        }

        $line->update(['quantity' => $data['quantity'], 'unit_price' => $variant->price]);
        return $this->payload($cart);
    }

    public function remove(Request $request, int $variantId){
        $cart = $this->cart($request);
        $cart->items()->where('productvariant_id', $variantId)->delete();
        return $this->payload($cart);
    }
    
    // ---- helpers ----

    private function cart(Request $request): Cart
    {
        if ($user = $request->user()) {
            return Cart::firstOrCreate(['user_id' => $user->user_id, 'status' => 0]);
        }

        $token = $request->header('X-Cart-Token');
        abort_unless($token && strlen($token) >= 16, 422, 'Missing cart token');

        return Cart::firstOrCreate(['session_token' => $token, 'user_id' => null, 'status' => 0]);
    }

    private function quantityError(int $qty, ProductVariant $variant): ?string
    {
        if ($qty > self::MAX_QUANTITY)          return 'You can buy at most ' . self::MAX_QUANTITY . ' of one item.';
        if ($qty > $variant->stock_qty)    return "Only {$variant->stock_qty} available.";
        return null;
    }

    /** Builds the cart JSON and fixes stale lines (FR6: removed items, stock and price changes). */
    private function payload(Cart $cart)
    {
        $notices = [];
        $items   = [];

        foreach ($cart->items()->with('variant.product')->get() as $line) {
            $v    = $line->variant;
            $p    = $v?->product;
            $name = $p?->name ?? 'An item';

            if (! $v || ! $p || ! $p->is_active || $v->stock_qty <= 0) {
                $line->delete();
                $notices[] = "{$name} is no longer available and was removed.";
                continue;
            }
            if ($line->quantity > $v->stock_qty) {
                $line->update(['quantity' => $v->stock_qty]);
                $notices[] = "Only {$v->stock_qty} of {$name} left, so the quantity was updated.";
            }
            if ((int) round($line->unit_price * 100) !== (int) round($v->price * 100)) {
                $line->update(['unit_price' => $v->price]);
                $notices[] = "The price of {$name} changed to RM " . number_format($v->price, 2) . '.';
            }

            $items[] = [
                'variant_id'  => $v->productvariant_id,
                'product_id'  => $p->product_id,
                'name'        => $p->name,
                'colour'      => $v->colour,
                'price_cents' => (int) round($v->price * 100),
                'quantity'    => $line->quantity,
                'stock'       => $v->stock_qty,
                'image_url'   => $p->image_url,
            ];
        }

        $subtotal = collect($items)->sum(fn ($i) => $i['price_cents'] * $i['quantity']);

        return response()->json(['data' => [
            'items'          => $items,
            'subtotal_cents' => $subtotal,
            'count'          => collect($items)->sum('quantity'),
            'notices'        => $notices,
        ]]);
    }
}
