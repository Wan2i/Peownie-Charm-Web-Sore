<?php
namespace App\Services;

use App\Models\Order;
use App\Models\OrderDetail;
use Illuminate\Support\Facades\Http;

class ToyyibPay
{
    private function cfg(string $key) { return config("shop.toyyibpay.$key"); }

    public function paymentUrl(string $billCode): string
    {
        return rtrim($this->cfg('base_url'), '/') . '/' . $billCode;
    }

    /** Creates a bill and returns its BillCode. Amount is sent in sen (RM 1.00 = 100). */
    public function createBill(Order $order, OrderDetail $detail): string
    {
        $response = Http::asForm()->timeout(15)->post($this->cfg('base_url') . '/index.php/api/createBill', [
            'userSecretKey'           => $this->cfg('secret_key'),
            'categoryCode'            => $this->cfg('category_code'),
            'billName'                => 'Peownie order ' . $order->order_id,          // max 30 chars, letters/numbers/space
            'billDescription'         => 'Peownie Charms order ' . $order->order_id,
            'billPriceSetting'        => 1,                                             // fixed price
            'billPayorInfo'           => 0,                                             // we already have their details
            'billAmount'              => (int) round($order->total * 100),
            'billReturnUrl'           => config('shop.return_url'),
            'billCallbackUrl'         => url('/api/payments/toyyibpay/callback'),
            'billExternalReferenceNo' => (string) $order->order_id,
            'billTo'                  => $detail->recipient_name,
            'billEmail'               => $detail->email,
            'billPhone'               => $detail->phone,
            'billPaymentChannel'      => 0,                                             // 0 = FPX
        ]);

        $code = $response->json('0.BillCode');

        if (! $response->successful() || ! $code) {
            throw new \RuntimeException('ToyyibPay createBill failed: HTTP ' . $response->status() . ' ' . $response->body());
        }

        return $code;
    }

    /** True only if ToyyibPay itself says this bill has a successful payment. */
    public function isPaid(string $billCode): bool
    {
        $response = Http::asForm()->timeout(15)->post($this->cfg('base_url') . '/index.php/api/getBillTransactions', [
            'billCode' => $billCode,
        ]);

        if (! $response->successful()) {
            throw new \RuntimeException('ToyyibPay getBillTransactions failed: HTTP ' . $response->status());
        }

        foreach ((array) $response->json() as $transaction) {
            if ((string) ($transaction['billpaymentStatus'] ?? '') === '1') {   // 1 = successful
                return true;
            }
        }
        return false;
    }
}