<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PoBatch;
use App\Services\MidtransService;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $statusFilter = $request->string('status')->toString();
        $batchFilter = $request->integer('batch_id');

        $orders = Order::query()
            ->with(['user', 'batch', 'items'])
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($batchFilter > 0, fn ($q) => $q->where('po_batch_id', $batchFilter))
            ->orderByDesc('id')
            ->get();

        $batches = PoBatch::with('product')->orderByDesc('id')->get();
        $selectedOrder = $request->integer('order_id')
            ? $orders->firstWhere('id', $request->integer('order_id'))
            : $orders->first();

        $selectedOrder?->load(['batch.product', 'payments', 'histories.actor']);

        $activeBatch = $batchFilter > 0
            ? $batches->firstWhere('id', $batchFilter)
            : ($selectedOrder ? $batches->firstWhere('id', $selectedOrder->po_batch_id) : $batches->first());

        $batchStats = null;
        $productionRecap = collect();

        if ($activeBatch) {
            $pendingCount = Order::query()
                ->where('po_batch_id', $activeBatch->id)
                ->whereIn('status', [
                    Order::STATUS_WAITING_PAYMENT,
                    Order::STATUS_WAITING_VERIFICATION,
                    Order::STATUS_NEEDS_REVISION,
                ])
                ->count();

            $paidReadyCount = Order::query()
                ->where('po_batch_id', $activeBatch->id)
                ->where('status', Order::STATUS_PAID)
                ->count();

            $productionRecap = OrderItem::query()
                ->selectRaw('variant_name_snapshot, SUM(quantity) as total_qty')
                ->whereHas('order', function ($q) use ($activeBatch): void {
                    $q->where('po_batch_id', $activeBatch->id)
                        ->whereIn('status', [
                            Order::STATUS_PAID,
                            Order::STATUS_IN_PRODUCTION,
                            Order::STATUS_SHIPPED,
                            Order::STATUS_COMPLETED,
                        ]);
                })
                ->groupBy('variant_name_snapshot')
                ->orderBy('variant_name_snapshot')
                ->get();

            $batchStats = [
                'pending_count' => $pendingCount,
                'paid_ready_count' => $paidReadyCount,
                'total_production_units' => (int) $productionRecap->sum('total_qty'),
                'can_start_production' => $activeBatch->status === 'closed' && $pendingCount === 0 && $paidReadyCount > 0,
            ];
        }

        return view('admin.orders', compact(
            'orders',
            'batches',
            'statusFilter',
            'batchFilter',
            'selectedOrder',
            'activeBatch',
            'batchStats',
            'productionRecap',
        ));
    }

    public function startBatchProduction(Request $request, PoBatch $batch, OrderService $orderService): RedirectResponse
    {
        $movedCount = $orderService->startBatchProduction($batch, $request->user());

        return redirect()->route('admin.orders.index', ['batch_id' => $batch->id])
            ->with('success', "Produksi {$batch->batch_code} dimulai: {$movedCount} pesanan Dibayar dipindahkan ke Diproduksi.");
    }

    public function approve(Request $request, Order $order, Payment $payment, OrderService $orderService): RedirectResponse
    {
        $orderService->approvePayment($order, $payment, $request->user());

        return redirect()->route('admin.orders.index', ['order_id' => $order->id])
            ->with('success', "Pembayaran {$order->order_number} disetujui (Status: Dibayar).");
    }

    public function reject(Request $request, Order $order, Payment $payment, OrderService $orderService): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $orderService->rejectPayment($order, $payment, $request->user(), $data['reason']);

        return redirect()->route('admin.orders.index', ['order_id' => $order->id])
            ->with('success', "Bukti pembayaran {$order->order_number} ditolak.");
    }

    public function advance(Request $request, Order $order, OrderService $orderService): RedirectResponse
    {
        $data = $request->validate([
            'target_status' => ['required', 'string'],
            'courier' => ['nullable', 'string', 'max:60'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $orderService->advanceFulfillment(
            $order,
            $request->user(),
            $data['target_status'],
            $data['courier'] ?? null,
            $data['tracking_number'] ?? null,
            $data['note'] ?? null
        );

        return redirect()->route('admin.orders.index', ['order_id' => $order->id])
            ->with('success', "Status {$order->order_number} berhasil diperbarui.");
    }

    public function cancel(
        Request $request,
        Order $order,
        OrderService $orderService,
        MidtransService $midtransService
    ): RedirectResponse {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $orderService->cancelOrderByAdmin($order, $request->user(), $data['reason'], $midtransService);

        return redirect()->route('admin.orders.index', ['order_id' => $order->id])
            ->with('success', "Pesanan {$order->order_number} dibatalkan via Midtrans dan kuota batch telah dikembalikan.");
    }
}