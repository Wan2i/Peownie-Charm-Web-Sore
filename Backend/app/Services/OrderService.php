<?php
namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(private ToyyibPay $toyyibPay) {}

    /** Cancels a PENDING order and puts its stock back. */
    public function cancel(Order $order, array $from = [Order::PENDING]): bool
    {
        return DB::transaction(function () use ($order, $from) {
            $locked = Order::lockForUpdate()->find($order->order_id);
            if (! $locked || ! in_array($locked->orderstatus_id, $from, true)) {
                return false;
            }

            foreach ($locked->items as $item) {
                ProductVariant::where('productvariant_id', $item->variant_id)->increment('stock_qty', $item->quantity);
                InventoryMovement::create([
                    'variant_id' => $item->variant_id,
                    'change_qty' => $item->quantity,
                    'reason'     => 'cancel',
                    'order_id'   => $locked->order_id,
                ]);
            }

            $locked->update(['orderstatus_id' => Order::CANCELLED]);
            return true;
        });
    }

    /** Asks ToyyibPay if the order was paid; if yes, marks it paid. Safe to call repeatedly. */
    public function syncPayment(Order $order): void
    {
        $code = $order->detail?->payment_ref;
        if ($order->orderstatus_id !== Order::PENDING || ! $code) {
            return;
        }
        if (! $this->toyyibPay->isPaid($code)) {
            return;
        }

        DB::transaction(function () use ($order) {
            $locked = Order::lockForUpdate()->find($order->order_id);
            if ($locked->orderstatus_id !== Order::PENDING) {
                return;                                   // another request already handled it
            }
            $locked->update(['orderstatus_id' => Order::PAID]);
            Payment::create([
                'order_id'         => $locked->order_id,
                'provider'         => 'toyyibpay',
                'amount'           => $locked->total,
                'paymentstatus_id' => 2,                  // succeeded
                'paid_at'          => now(),
            ]);
        });
    }
}