<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PoBatch;
use App\Models\Product;
use App\Support\SimpleXlsxWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    private const PAID_STATUSES = [
        Order::STATUS_PAID,
        Order::STATUS_IN_PRODUCTION,
        Order::STATUS_SHIPPED,
        Order::STATUS_COMPLETED,
    ];

    private const RESERVED_STATUSES = [
        Order::STATUS_WAITING_PAYMENT,
        Order::STATUS_WAITING_VERIFICATION,
        Order::STATUS_NEEDS_REVISION,
    ];

    public function index(Request $request): View
    {
        $filters = $this->extractFilters($request);
        $salesOrders = $this->getSalesOrders($filters);

        $allProducts = Product::query()->orderBy('name')->get(['id', 'name']);
        $allBatches = PoBatch::query()->with('product:id,name')->orderByDesc('id')->get();
        $variantSummary = $this->buildVariantSummary($filters['batchId']);

        return view('admin.reports', [
            'salesOrders' => $salesOrders,
            'products' => $allProducts,
            'batches' => $allBatches,
            'variantSummary' => $variantSummary,
            'filters' => $filters,
            'totalOrders' => $salesOrders->count(),
            'totalSales' => (int) $salesOrders->sum('subtotal'),
            'totalShipping' => (int) $salesOrders->sum('shipping_cost'),
        ]);
    }

    public function exportSales(Request $request): Response
    {
        $filters = $this->extractFilters($request);
        $salesOrders = $this->getSalesOrders($filters);

        $rows = [
            ['No. PO', 'Pelanggan', 'Produk', 'Batch', 'Status', 'Tanggal Verifikasi (WIB)', 'Subtotal Barang (Rp)', 'Ongkir (Rp)', 'Total Transaksi (Rp)'],
        ];

        foreach ($salesOrders as $order) {
            $verifiedAt = $this->resolveVerifiedAt($order);
            $rows[] = [
                $order->order_number,
                $order->user->name ?? '-',
                $order->batch?->product?->name ?? '-',
                $order->batch->batch_code ?? '-',
                $order->statusLabel(),
                $verifiedAt?->timezone('Asia/Jakarta')->format('Y-m-d H:i') ?? '-',
                (int) $order->subtotal,
                (int) $order->shipping_cost,
                (int) $order->total_amount,
            ];
        }

        // Baris ringkasan total identik dengan tampilan (BR-08: subtotal terpisah dari ongkir)
        $rows[] = [];
        $rows[] = [
            'RINGKASAN',
            'Jumlah Pesanan: ' . $salesOrders->count(),
            '',
            '',
            '',
            'TOTAL',
            (int) $salesOrders->sum('subtotal'),
            (int) $salesOrders->sum('shipping_cost'),
            (int) $salesOrders->sum('total_amount'),
        ];

        $xlsxBinary = SimpleXlsxWriter::generate($rows, 'Laporan Penjualan PO');
        $filename = 'laporan-penjualan-alaiya-' . now('Asia/Jakarta')->format('Ymd') . '.xlsx';

        return response($xlsxBinary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    public function exportQuota(Request $request): StreamedResponse
    {
        $variantSummary = $this->buildVariantSummary($request->integer('batch_id'));

        return response()->streamDownload(function () use ($variantSummary): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Produk', 'Varian', 'Unit Dibayar (Produksi)', 'Unit Dicadangkan']);
            foreach ($variantSummary as $row) {
                fputcsv($out, [$row['product'], $row['variant'], $row['paid_units'], $row['reserved_units']]);
            }
            fclose($out);
        }, 'rekap-kuota-produksi-alaiya-' . now('Asia/Jakarta')->format('Ymd') . '.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array{productId: int, batchId: int, dateFrom: string, dateTo: string}
     */
    private function extractFilters(Request $request): array
    {
        return [
            'productId' => $request->integer('product_id'),
            'batchId' => $request->integer('batch_id'),
            'dateFrom' => trim($request->string('date_from')->toString()),
            'dateTo' => trim($request->string('date_to')->toString()),
        ];
    }

    /**
     * Query tunggal RPT-01 (BR-08) untuk tampilan web dan ekspor .xlsx.
     *
     * @param  array{productId: int, batchId: int, dateFrom: string, dateTo: string}  $filters
     * @return Collection<int, Order>
     */
    private function getSalesOrders(array $filters): Collection
    {
        $appTimezone = (string) config('app.timezone', 'Asia/Jakarta');
        $fromBoundary = $filters['dateFrom'] !== ''
            ? Carbon::parse($filters['dateFrom'], 'Asia/Jakarta')->startOfDay()->timezone($appTimezone)
            : null;
        $toBoundary = $filters['dateTo'] !== ''
            ? Carbon::parse($filters['dateTo'], 'Asia/Jakarta')->endOfDay()->timezone($appTimezone)
            : null;

        return Order::query()
            ->with(['user:id,name', 'batch.product:id,name', 'payments'])
            ->whereIn('status', self::PAID_STATUSES)
            ->whereHas('payments', fn (Builder $pq) => $this->applyValidPaymentConstraint($pq))
            ->when($filters['batchId'] > 0, fn (Builder $q) => $q->where('po_batch_id', $filters['batchId']))
            ->when($filters['productId'] > 0, fn (Builder $q) => $q->whereHas('batch', fn (Builder $bq) => $bq->where('product_id', $filters['productId'])))
            ->when($fromBoundary !== null || $toBoundary !== null, function (Builder $q) use ($fromBoundary, $toBoundary): void {
                $q->where(function (Builder $dateQuery) use ($fromBoundary, $toBoundary): void {
                    $dateQuery->where(function (Builder $orderPaidQuery) use ($fromBoundary, $toBoundary): void {
                        $orderPaidQuery->whereNotNull('paid_at');
                        if ($fromBoundary !== null) {
                            $orderPaidQuery->where('paid_at', '>=', $fromBoundary);
                        }
                        if ($toBoundary !== null) {
                            $orderPaidQuery->where('paid_at', '<=', $toBoundary);
                        }
                    })->orWhere(function (Builder $legacyQuery) use ($fromBoundary, $toBoundary): void {
                        $legacyQuery->whereNull('paid_at')->whereHas('payments', function (Builder $pq) use ($fromBoundary, $toBoundary): void {
                            $this->applyValidPaymentConstraint($pq);
                            if ($fromBoundary !== null) {
                                $pq->where('verified_at', '>=', $fromBoundary);
                            }
                            if ($toBoundary !== null) {
                                $pq->where('verified_at', '<=', $toBoundary);
                            }
                        });
                    });
                });
            })
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->get();
    }

    private function applyValidPaymentConstraint(Builder $query): void
    {
        $query->where(function (Builder $valid): void {
            $valid->where('transaction_status', Payment::TX_SETTLEMENT)
                ->orWhere(function (Builder $capture): void {
                    $capture->where('transaction_status', Payment::TX_CAPTURE)
                        ->where('fraud_status', 'accept');
                })
                ->orWhere('status', Payment::TX_SETTLEMENT)
                ->orWhere('status', 'approved');
        });
    }

    private function resolveVerifiedAt(Order $order): ?Carbon
    {
        if ($order->paid_at !== null) {
            return $order->paid_at;
        }

        $validPayment = $order->payments->first(
            fn (Payment $p): bool => $p->isMidtransPaid() || $p->status === 'approved'
        );

        return $validPayment?->paid_at ?? $validPayment?->verified_at;
    }

    private function buildVariantSummary(int $batchId): \Illuminate\Support\Collection
    {
        $items = OrderItem::query()
            ->with(['order'])
            ->whereHas('order', function (Builder $q) use ($batchId): void {
                $q->whereIn('status', array_merge(self::PAID_STATUSES, self::RESERVED_STATUSES));
                if ($batchId > 0) {
                    $q->where('po_batch_id', $batchId);
                }
            })
            ->get();

        return $items->groupBy(fn (OrderItem $i): string => $i->product_name_snapshot . '||' . $i->variant_name_snapshot)
            ->map(function ($group): array {
                $first = $group->first();

                return [
                    'product' => $first->product_name_snapshot,
                    'variant' => $first->variant_name_snapshot,
                    'paid_units' => $group->filter(fn (OrderItem $i): bool => in_array($i->order->status, self::PAID_STATUSES, true))->sum('quantity'),
                    'reserved_units' => $group->filter(fn (OrderItem $i): bool => in_array($i->order->status, self::RESERVED_STATUSES, true))->sum('quantity'),
                ];
            })
            ->values();
    }
}