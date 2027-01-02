<?php
namespace App\Http\Controllers\Api;

use App\Models\Order;
use App\Services\OrderService;
use App\Services\ToyyibPay;
use Illuminate\Http\Request;

class OrderController
{
    private const LABELS = [1 => 'Pending Payment', 2 => 'Processing', 3 => 'Shipped', 4 => 'Delivered', 5 => 'Cancelled'];

    /** Logged-in customer's order history (FR9). */
    public function index(Request $request){
        $orders = Order::where('user_id', $request->user()->user_id)->orderByDesc('order_id')->get();

        return response()->json(['data' => $orders->map(fn ($o) => [
            'order_id'    => $o->order_id,
            'status'      => self::LABELS[$o->orderstatus_id] ?? 'Unknown',
            'total_cents' => (int) round($o->total * 100),
            'created_at'  => $o->created_at,
        ])]);
    }

    /** Order confirmation (FR8). Guests must pass ?email= matching the order. */
    public function show(Request $request, Order $order, OrderService $service, ToyyibPay $toyyibPay){
        $order->load('detail');

        $user    = $request->user();
        $isOwner = $user && $user->user_id === $order->user_id;
        $isAdmin = $user?->role?->description === 'admin';
        $email   = (string) $request->query('email');
        $emailOk = $email !== '' && strcasecmp($email, (string) $order->detail?->email) === 0;

        abort_unless($isOwner || $isAdmin || $emailOk, 404);   // 404, so we don't reveal which orders exist

        try {
            $service->syncPayment($order);                      // ask ToyyibPay if it was paid
        } catch (\Throwable $e) {
            report($e);                                         // gateway down: still show the order
        }

        $order = $order->fresh(['detail', 'items.variant.product', 'payments']);
        $d     = $order->detail;

        return response()->json(['data' => [
            'order_id'         => $order->order_id,
            'status'           => self::LABELS[$order->orderstatus_id] ?? 'Unknown',
            'payment_status'   => $order->payments->contains('paymentstatus_id', 2) ? 'paid' : 'unpaid',
            'subtotal_cents'   => (int) round($order->subtotal * 100),
            'delivery_fee_cents' => (int) round($order->delivery_fee * 100),
            'total_cents'      => (int) round($order->total * 100),
            'created_at'       => $order->created_at,
            'items'            => $order->items->map(fn ($i) => [
                'name'             => $i->variant?->product?->name,
                'colour'           => $i->variant?->colour,
                'quantity'         => $i->quantity,
                'unit_price_cents' => (int) round($i->unit_price * 100),
                'line_total_cents' => (int) round($i->line_total * 100),
            ]),
            'delivery'         => [
                'recipient_name'  => $d->recipient_name,
                'phone'           => $d->phone,
                'email'           => $d->email,
                'address'         => "{$d->line1}, {$d->postcode} {$d->city}, {$d->state}, {$d->country}",
                'courier'         => $d->courier,
                'tracking_number' => $d->tracking_number,
            ],
            'payment_url'      => ($order->orderstatus_id === Order::PENDING && $d->payment_ref)
                                    ? $toyyibPay->paymentUrl($d->payment_ref) : null,
        ]]);
    }

    public function cancel(Request $request, Order $order, OrderService $service)    {
        $order->load('detail');
        $user    = $request->user();
        $isOwner = $user && $user->user_id === $order->user_id;
        $email   = (string) $request->input('email');
        abort_unless($isOwner || ($email !== '' && strcasecmp($email, (string) $order->detail?->email) === 0), 404);

        try {
            $service->syncPayment($order);     // record a payment we haven't seen yet
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message' => 'Cannot check payment right now. Please try again.'], 502);
        }

        if (! $service->cancel($order, [Order::PENDING, Order::PAID])) {
            return response()->json(['message' => 'This order can no longer be cancelled.'], 422);
        }

        return response()->json(['message' => 'Order cancelled. If you paid, the store will refund you.']);
    }
}