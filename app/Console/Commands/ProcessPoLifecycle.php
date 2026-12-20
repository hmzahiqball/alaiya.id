<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\PoBatch;
use App\Services\MidtransService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProcessPoLifecycle extends Command
{
    protected $signature = 'po:process-lifecycle';

    protected $description = 'Menutup batch PO yang melewati end_at dan mengkedaluwarsakan pesanan Menunggu Pembayaran lewat 24 jam secara idempoten (BR-03, BR-10, AC-12).';

    public function handle(MidtransService $midtransService): int
    {
        $closedBatches = DB::transaction(function (): int {
            $overdueBatches = PoBatch::query()
                ->where('status', 'open')
                ->where('end_at', '<', now())
                ->lockForUpdate()
                ->get();

            foreach ($overdueBatches as $batch) {
                $batch->update(['status' => 'closed']);
            }

            return $overdueBatches->count();
        });

        $overdueOrders = Order::query()
            ->where('status', Order::STATUS_WAITING_PAYMENT)
            ->where('payment_deadline', '<', now())
            ->get();

        $expiredCount = 0;
        foreach ($overdueOrders as $order) {
            $expired = $midtransService->expireOrderIfOverdue(
                $order,
                'Pesanan kedaluwarsa melewati tenggat pembayaran 24 jam (Scheduler Sistem). Kuota batch dikembalikan tepat satu kali.'
            );
            if ($expired) {
                $expiredCount++;
            }
        }

        $this->info("Siklus PO selesai: {$closedBatches} batch ditutup, {$expiredCount} pesanan kedaluwarsa & kuota dilepas.");

        return self::SUCCESS;
    }
}
