<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ResolvesCart;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\ProductVariant;
use App\Services\OrderService;
use App\Services\ToyyibPay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CheckoutController
{
    use ResolvesCart;

    public function store(Request $request, ToyyibPay $toyyibPay, OrderService $orders)
    {
        $data = $request->validate([
            'email'           => 'required|email|max:255',
            'recipient_name'  => 'required|string|max:150',
            'phone'           => ['required', 'regex:/^[0-9+\-\s]{8,20}$/'],//accept +, -, space, 8-20 chars
            'line1'           => 'required|string|max:255',
            'city'            => 'required|string|max:100',
            'postcode'        => ['required', 'regex:/^\d{5}$/'],
            'state'           => ['required', Rule::in(config('shop.states'))],
            'idempotency_key' => 'required|string|min:16|max:64',
        ]);

        // Same key = same click sent twice: return the order we already made.
        if ($existing = OrderDetail::where('idempotency_key', $data['idempotency_key'])->first()) {
            $existingOrder = Order::find($existing->order_id);
            if ($existingOrder->orderstatus_id === Order::CANCELLED || !$existing->payment_ref) {
                return response()->json(['message' => 'This checkout attempt is expired. Please try again.'], 409);

            }

            return $this->response($existingOrder, $existing, $toyyibPay);
        }

        $cart = $this->cart($request);

        $order = DB::transaction(function () use ($data, $request, $cart) {
            $lines = $cart->items()->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['cart' => 'Your bag is empty.']);
            }

            // Lock the variant rows so two buyers can't take the last piece.
            $variants = ProductVariant::with('product')
                ->whereIn('productvariant_id', $lines->pluck('productvariant_id'))
                ->lockForUpdate()->get()->keyBy('productvariant_id');

            $subtotalCents = 0;
            $rows = [];

            foreach ($lines as $line) {
                $variant = $variants[$line->productvariant_id] ?? null;
                $name    = $variant?->product?->name ?? 'An item';

                if (! $variant || ! $variant->product->is_active) {
                    throw ValidationException::withMessages(['cart' => "{$name} is no longer available."]);
                }
                if ($line->quantity > $variant->stock_qty) {
                    throw ValidationException::withMessages(['cart' => "Only {$variant->stock_qty} of {$name} left."]);
                }

                $priceCents = (int) round($variant->price * 100);   // always the CURRENT database price
                $lineCents  = $priceCents * $line->quantity;
                if ($lineCents > 99999) {                           // order_items.line_total is decimal(5,2)
                    throw ValidationException::withMessages(['cart' => "Quantity of {$name} is too large."]);
                }

                $subtotalCents += $lineCents;
                $rows[] = [$variant, $line->quantity, $priceCents, $lineCents];
            }

            $east     = in_array($data['state'], config('shop.east_states'), true);
            $feeCents = (int) round(config('shop.delivery_fees.' . ($east ? 'east' : 'west')) * 100);

            $order = Order::create([
                'user_id'        => $request->user()?->user_id ?? config('shop.guest_user_id'),
                'orderstatus_id' => Order::PENDING,
                'subtotal'       => $subtotalCents / 100,
                'delivery_fee'   => $feeCents / 100,
                'total'          => ($subtotalCents + $feeCents) / 100,
            ]);

            foreach ($rows as [$variant, $qty, $priceCents, $lineCents]) {
                $order->items()->create([
                    'variant_id' => $variant->productvariant_id,
                    'unit_price' => $priceCents / 100,
                    'quantity'   => $qty,
                    'line_total' => $lineCents / 100,
                ]);
                $variant->decrement('stock_qty', $qty);
                InventoryMovement::create([
                    'variant_id' => $variant->productvariant_id,
                    'change_qty' => -$qty,
                    'reason'     => 'order',
                    'order_id'   => $order->order_id,
                ]);
            }

            OrderDetail::create([
                'order_id'        => $order->order_id,
                'email'           => $data['email'],
                'recipient_name'  => $data['recipient_name'],
                'phone'           => $data['phone'],
                'line1'           => $data['line1'],
                'city'            => $data['city'],
                'postcode'        => $data['postcode'],
                'state'           => $data['state'],
                'country'         => 'Malaysia',
                'idempotency_key' => $data['idempotency_key'],
            ]);

            $cart->update(['status' => 1]);   // checked out

            return $order;
        });

        // Network call stays OUTSIDE the transaction.
        $detail = OrderDetail::find($order->order_id);
        try {
            $detail->update(['payment_ref' => $toyyibPay->createBill($order, $detail)]);
        } catch (\Throwable $e) {
            report($e);
            $orders->cancel($order);          // give the stock back
            $cart->update(['status' => 0]);   // back to active
            return response()->json(['message' => 'Payment service is unavailable. Please try again.'], 502);
        }

        return $this->response($order, $detail->fresh(), $toyyibPay, 201);
    }

    private function response(Order $order, OrderDetail $detail, ToyyibPay $toyyibPay, int $status = 200)
    {
        return response()->json(['data' => [
            'order_id'    => $order->order_id,
            'total_cents' => (int) round($order->total * 100),
            'payment_url' => $detail->payment_ref ? $toyyibPay->paymentUrl($detail->payment_ref) : null,
        ]], $status);
    }
}