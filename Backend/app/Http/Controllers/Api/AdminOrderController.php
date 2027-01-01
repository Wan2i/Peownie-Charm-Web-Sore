<?php

namespace App\Http\Controllers\Api;

use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\Request;

class AdminOrderController
{
    public function index(Request $request)
    {
        $orders = Order::with('detail', 'payments')
            ->when($request->status, fn ($q, $s) => $q->where('orderstatus_id', $s))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('order_id', $s)
                ->orWhereHas('detail', fn ($d) => $d->where('email', 'like', "%{$s}%")
                    ->orWhere('recipient_name', 'like', "%{$s}%"))))
            ->orderByDesc('order_id')
            ->paginate(20);

        // cancelled but money still held = admin must refund
        $orders->getCollection()->each(fn ($o) => $o->setAttribute('refund_needed',
            $o->orderstatus_id === Order::CANCELLED && $o->payments->contains('paymentstatus_id', 2)));

        return response()->json($orders);
    }

    public function show(Order $order)
    {
        return response()->json(['data' => $order->load('detail', 'items.variant.product', 'payments')]);
    }

    public function ship(Request $request, Order $order)
    {
        $data = $request->validate([
            'courier'         => 'required|string|max:50',
            'tracking_number' => 'required|string|max:100',
        ]);

        // SHIPPED is allowed too, to correct a wrong tracking number
        abort_unless(in_array($order->orderstatus_id, [Order::PAID, Order::SHIPPED], true), 422, 'Only paid orders can be shipped.');

        $order->detail()->update($data);
        $order->update(['orderstatus_id' => Order::SHIPPED]);

        return $this->show($order);
    }

    public function deliver(Order $order)
    {
        abort_unless($order->orderstatus_id === Order::SHIPPED, 422, 'Only shipped orders can be delivered.');
        $order->update(['orderstatus_id' => Order::DELIVERED]);

        return $this->show($order);
    }

    public function cancel(Order $order, OrderService $service)
    {
        $service->syncPayment($order->load('detail'));
        abort_unless($service->cancel($order, [Order::PENDING, Order::PAID]), 422, 'This order can no longer be cancelled.');

        return $this->show($order->fresh());
    }

    // Send the money back in ToyyibPay or by bank transfer first, then record it here
    public function refunded(Order $order)
    {
        abort_unless($order->orderstatus_id === Order::CANCELLED, 422, 'Cancel the order first.');
        $count = $order->payments()->where('paymentstatus_id', 2)->update(['paymentstatus_id' => 4]);
        abort_unless($count > 0, 422, 'There is no payment to refund.');

        return $this->show($order);
    }
}