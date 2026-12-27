<?php
namespace App\Http\Controllers\Api;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\OrderService;
use Illuminate\Http\Request;

class PaymentController
{
    public function toyyibpayCallback(Request $request, OrderService $orders)
    {
        // The posted status is NOT trusted. We only use the bill code to find the order,
        // then ask ToyyibPay directly.
        $detail = OrderDetail::where('payment_ref', (string) $request->input('billcode'))->first();

        if ($detail) {
            try {
                $orders->syncPayment(Order::find($detail->order_id));
            } catch (\Throwable $e) {
                report($e);
                return response('Error', 500);        // ToyyibPay can retry
            }
        }

        return response('OK');
    }
}