<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('orders:expire')]
#[Description('Command description')]
class ExpirePendingOrders extends Command
{
    protected $signature = 'orders:expire';
    protected $description = 'Cancel unpaid orders older than the expiry window and put their stock back';

    public function handle()
    {
        $stale = Order::with('details')
            ->where('orderstatus_id', Order::PENDING)
            ->where('created_at < NOW() - INTERVAL ? MINUTE', [config('shop.pending_expiry_minutes')])
        ;

        $cancelled = 0;

        foreach ($stale as $order) {
            try {
                $orders->syncPayment($order);   // maybe they paid and we haven't heard yet
                $order->refresh();

                if ($order->orderstatus_id !== Order::PENDING) {
                    continue;                   // it turned out to be paid: leave it alone
                }

                $orders->cancel($order);        // restocks and writes 'cancel' movements
                $cancelled++;
            } catch (\Throwable $e) {
                report($e);                     // gateway unreachable: try again next run
            }
        }

        $this->info("Checked {$stale->count()} stale order(s), cancelled {$cancelled}.");
        return self::SUCCESS;
    }
}