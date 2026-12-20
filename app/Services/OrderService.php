<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PoBatch;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class OrderService
{
    public const FLAT_SHIPPING_COST = 12000;

    public function createFromCart(User $user, array $cart, array $shipping): Order
    {
        $batchId = $cart['batch_id'] ?? null;
        $items = $cart['items'] ?? [];

        if (!$batchId || empty($items)) {
            throw ValidationException::withMessages(['cart' => 'Keranjang PO Anda masih kosong.']);
        }

        return DB::transaction(function () use ($user, $batchId, $items, $shipping) {
            /** @var PoBatch $batch */
            $batch = PoBatch::query()
                ->with('product')
                ->whereKey($batchId)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$batch->product || !$batch->product->is_active) {
                throw ValidationException::withMessages(['cart' => 'Produk sudah tidak aktif.']);
            }

            if (now()->lt($batch->start_at)) {
                throw ValidationException::withMessages(['cart' => 'Periode pemesanan Batch PO ini belum dimulai (AC-33).']);
            }

            if ($batch->status !== 'open' || now()->gt($batch->end_at)) {
                throw ValidationException::withMessages(['cart' => 'Batch PO sudah ditutup atau di luar periode pemesanan (AC-09).']);
            }

            $totalQty = collect($items)->sum(fn ($i) => (int) ($i['quantity'] ?? 0));
            if ($totalQty <= 0) {
                throw ValidationException::withMessages(['cart' => 'Jumlah pesanan harus lebih dari 0.']);
            }

            $subtotal = 0;
            $preparedItems = [];

            foreach ($items as $item) {
                // BR-06 & AC-09: Pastikan tidak ada item dari batch lain di dalam payload keranjang
                if (isset($item['batch_id']) && (int) $item['batch_id'] !== (int) $batch->id) {
                    throw ValidationException::withMessages(['cart' => 'Satu pesanan tidak boleh memuat barang dari dua batch PO berbeda (BR-06 / AC-09).']);
                }

                $variant = ProductVariant::query()
                    ->whereKey($item['variant_id'] ?? null)
                    ->first();

                if (!$variant || (int) $variant->product_id !== (int) $batch->product_id) {
                    throw ValidationException::withMessages(['cart' => 'Satu pesanan tidak boleh memuat varian dari produk/batch PO berbeda (BR-06 / AC-09).']);
                }

                if (!$variant->is_active) {
                    throw ValidationException::withMessages(['cart' => "Varian warna '{$variant->color_name}' sudah tidak aktif (AC-32)."]);
                }

                $qty = (int) $item['quantity'];
                $unitPrice = (int) $batch->product->price;
                $lineTotal = $unitPrice * $qty;
                $subtotal += $lineTotal;

                $preparedItems[] = [
                    'product_variant_id' => $variant->id,
                    'product_name_snapshot' => $batch->product->name,
                    'variant_name_snapshot' => $variant->color_name,
                    'unit_price' => $unitPrice,
                    'quantity' => $qty,
                    'line_total' => $lineTotal,
                ];
            }

            // AC-08: Kunci baris po_batches (lockForUpdate) mencegah overbooking saat 2 pelanggan checkout bersamaan
            if ($batch->remainingQuota() < $totalQty) {
                throw ValidationException::withMessages([
                    'cart' => 'Kuota batch tidak mencukupi. Sisa kuota saat ini: ' . $batch->remainingQuota() . ' pcs (AC-08).',
                ]);
            }

            $batch->increment('allocated_units', $totalQty);

            $seq = (int) Order::max('id') + 1;
            do {
                $orderNumber = 'PO-' . now()->format('Y') . '-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
                $seq++;
            } while (Order::where('order_number', $orderNumber)->exists());

            $shippingCost = self::FLAT_SHIPPING_COST;

            $order = Order::create([
                'order_number' => $orderNumber,
                'user_id' => $user->id,
                'po_batch_id' => $batch->id,
                'recipient_name' => $shipping['recipient_name'],
                'recipient_phone' => $shipping['recipient_phone'],
                'shipping_address' => $shipping['shipping_address'],
                'postal_code' => $shipping['postal_code'],
                'courier' => $shipping['courier'],
                'shipping_cost' => $shippingCost,
                'subtotal' => $subtotal,
                'total_amount' => $subtotal + $shippingCost,
                'payment_deadline' => now()->addHours(24),
                'status' => Order::STATUS_WAITING_PAYMENT,
            ]);

            foreach ($preparedItems as $pItem) {
                $order->items()->create($pItem);
            }

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => Order::STATUS_WAITING_PAYMENT,
                'changed_by' => $user->id,
                'note' => "Pesanan dibuat. Kuota {$totalQty} pcs dicadangkan selama 24 jam.",
            ]);

            return $order;
        });
    }

    public function uploadProof(Order $order, User $actor, string $proofPath): Payment
    {
        return DB::transaction(function () use ($order, $actor, $proofPath) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (!$locked->canUploadProof()) {
                throw ValidationException::withMessages([
                    'proof' => 'Bukti pembayaran hanya dapat dikirim sebelum tenggat pada pesanan Menunggu Pembayaran atau Perlu Perbaikan.',
                ]);
            }

            $payment = $locked->payments()->create([
                'proof_path' => $proofPath,
                'amount' => $locked->total_amount,
                'status' => 'pending',
            ]);

            $prev = $locked->status;
            $locked->update(['status' => Order::STATUS_WAITING_VERIFICATION]);

            OrderStatusHistory::create([
                'order_id' => $locked->id,
                'from_status' => $prev,
                'to_status' => Order::STATUS_WAITING_VERIFICATION,
                'changed_by' => $actor->id,
                'note' => 'Pelanggan mengunggah bukti transfer untuk verifikasi admin.',
            ]);

            return $payment;
        });
    }

    public function approvePayment(Order $order, Payment $payment, User $admin): void
    {
        DB::transaction(function () use ($order, $payment, $admin) {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->status !== Order::STATUS_WAITING_VERIFICATION) {
                throw ValidationException::withMessages(['status' => 'Pesanan tidak berada pada status Menunggu Verifikasi.']);
            }

            $payment->update([
                'status' => 'approved',
                'verified_by' => $admin->id,
                'verified_at' => now(),
                'rejection_reason' => null,
            ]);

            $lockedOrder->update(['status' => Order::STATUS_PAID]);

            OrderStatusHistory::create([
                'order_id' => $lockedOrder->id,
                'from_status' => Order::STATUS_WAITING_VERIFICATION,
                'to_status' => Order::STATUS_PAID,
                'changed_by' => $admin->id,
                'note' => 'Pembayaran disetujui oleh Admin.',
            ]);
        });
    }

    public function rejectPayment(Order $order, Payment $payment, User $admin, string $reason): void
    {
        DB::transaction(function () use ($order, $payment, $admin, $reason) {
            $lockedOrder = Order::query()->with('items')->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->status !== Order::STATUS_WAITING_VERIFICATION) {
                throw ValidationException::withMessages(['status' => 'Pesanan tidak berada pada status Menunggu Verifikasi.']);
            }

            $payment->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'verified_by' => $admin->id,
                'verified_at' => now(),
            ]);

            if (now()->gt($lockedOrder->payment_deadline)) {
                $this->releaseQuotaAndTerminate($lockedOrder, Order::STATUS_EXPIRED, $admin->id, "Bukti ditolak setelah tenggat: {$reason}");
            } else {
                $lockedOrder->update(['status' => Order::STATUS_NEEDS_REVISION]);
                OrderStatusHistory::create([
                    'order_id' => $lockedOrder->id,
                    'from_status' => Order::STATUS_WAITING_VERIFICATION,
                    'to_status' => Order::STATUS_NEEDS_REVISION,
                    'changed_by' => $admin->id,
                    'note' => "Bukti ditolak: {$reason}. Silakan unggah ulang sebelum tenggat.",
                ]);
            }
        });
    }

    public function cancelOrder(Order $order, ?User $actor, string $reason, bool $expired = false): void
    {
        DB::transaction(function () use ($order, $actor, $reason, $expired) {
            $lockedOrder = Order::query()->with('items')->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (!in_array($lockedOrder->status, [Order::STATUS_WAITING_PAYMENT, Order::STATUS_NEEDS_REVISION], true)) {
                throw ValidationException::withMessages(['status' => 'Hanya pesanan Menunggu Pembayaran atau Perlu Perbaikan yang dapat dibatalkan.']);
            }

            $targetStatus = $expired ? Order::STATUS_EXPIRED : Order::STATUS_CANCELLED;
            $this->releaseQuotaAndTerminate($lockedOrder, $targetStatus, $actor?->id, $reason);
        });
    }

    public function startBatchProduction(PoBatch $batch, User $admin): int
    {
        return DB::transaction(function () use ($batch, $admin): int {
            /** @var PoBatch $lockedBatch */
            $lockedBatch = PoBatch::query()
                ->whereKey($batch->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBatch->status !== 'closed') {
                throw ValidationException::withMessages([
                    'batch' => 'Produksi batch hanya dapat dimulai setelah batch berstatus Ditutup (BR-05 / AC-16).',
                ]);
            }

            $hasPendingInBatch = Order::query()
                ->where('po_batch_id', $lockedBatch->id)
                ->whereIn('status', [
                    Order::STATUS_WAITING_PAYMENT,
                    Order::STATUS_WAITING_VERIFICATION,
                    Order::STATUS_NEEDS_REVISION,
                ])
                ->lockForUpdate()
                ->exists();

            if ($hasPendingInBatch) {
                throw ValidationException::withMessages([
                    'batch' => 'Masih ada pesanan Menunggu Pembayaran pada batch ini. Putuskan seluruh pembayaran tertunda terlebih dahulu (BR-05 / AC-16).',
                ]);
            }

            $paidOrders = Order::query()
                ->where('po_batch_id', $lockedBatch->id)
                ->where('status', Order::STATUS_PAID)
                ->lockForUpdate()
                ->get();

            if ($paidOrders->isEmpty()) {
                throw ValidationException::withMessages([
                    'batch' => 'Tidak ada pesanan berstatus Dibayar yang siap dipindahkan ke Diproduksi pada batch ini.',
                ]);
            }

            foreach ($paidOrders as $paidOrder) {
                $paidOrder->update(['status' => Order::STATUS_IN_PRODUCTION]);

                OrderStatusHistory::create([
                    'order_id' => $paidOrder->id,
                    'from_status' => Order::STATUS_PAID,
                    'to_status' => Order::STATUS_IN_PRODUCTION,
                    'changed_by' => $admin->id,
                    'note' => "Produksi batch {$lockedBatch->batch_code} dimulai oleh Admin.",
                ]);
            }

            return $paidOrders->count();
        });
    }

    public function cancelOrderByAdmin(
        Order $order,
        User $admin,
        string $reason,
        MidtransService $midtransService
    ): void {
        if (in_array($order->status, [
            Order::STATUS_PAID,
            Order::STATUS_IN_PRODUCTION,
            Order::STATUS_SHIPPED,
            Order::STATUS_COMPLETED,
        ], true)) {
            throw ValidationException::withMessages([
                'status' => 'Pembatalan ditolak: pesanan yang sudah dibayar menunggu kebijakan refund dari owner (BR-09 / FB-06).',
            ]);
        }

        if (in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_EXPIRED], true)) {
            throw ValidationException::withMessages([
                'status' => 'Pesanan ini sudah berstatus ' . $order->statusLabel() . ' dan tidak dapat dibatalkan ulang (AC-17).',
            ]);
        }

        if ($order->status !== Order::STATUS_WAITING_PAYMENT) {
            throw ValidationException::withMessages([
                'status' => 'Hanya pesanan berstatus Menunggu Pembayaran yang dapat dibatalkan oleh Admin (BR-09).',
            ]);
        }

        try {
            $gateway = $midtransService->cancelTransaction($order, $admin);
        } catch (HttpException $e) {
            throw ValidationException::withMessages(['status' => $e->getMessage()]);
        }

        if (!$gateway['cancelled']) {
            throw ValidationException::withMessages(['status' => $gateway['message']]);
        }

        DB::transaction(function () use ($order, $admin, $reason): void {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->with('items')
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status !== Order::STATUS_WAITING_PAYMENT) {
                throw ValidationException::withMessages([
                    'status' => 'Status pesanan telah berubah menjadi ' . $lockedOrder->statusLabel() . '; pembatalan ditolak.',
                ]);
            }

            $this->releaseQuotaAndTerminate($lockedOrder, Order::STATUS_CANCELLED, $admin->id, $reason);
        });
    }

    public function advanceFulfillment(
        Order $order,
        User $admin,
        string $targetStatus,
        ?string $courier = null,
        ?string $trackingNumber = null,
        ?string $note = null
    ): void {
        DB::transaction(function () use ($order, $admin, $targetStatus, $courier, $trackingNumber, $note): void {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->status === Order::STATUS_PAID && $targetStatus === Order::STATUS_IN_PRODUCTION) {
                throw ValidationException::withMessages([
                    'status' => 'Pemindahan ke Diproduksi wajib dilakukan sekaligus per batch melalui tombol "Mulai Produksi Batch" (BR-05).',
                ]);
            }

            $allowedTransitions = [
                Order::STATUS_IN_PRODUCTION => Order::STATUS_SHIPPED,
                Order::STATUS_SHIPPED => Order::STATUS_COMPLETED,
            ];

            if (($allowedTransitions[$lockedOrder->status] ?? null) !== $targetStatus) {
                throw ValidationException::withMessages([
                    'status' => 'Transisi status tidak valid: urutan wajib Dibayar -> Diproduksi -> Dikirim -> Selesai tanpa lompat atau mundur (BR-05 / AC-16).',
                ]);
            }

            if ($targetStatus === Order::STATUS_SHIPPED) {
                $cleanCourier = trim((string) $courier);
                $cleanResi = trim((string) $trackingNumber);

                if ($cleanCourier === '' || $cleanResi === '') {
                    throw ValidationException::withMessages([
                        'tracking_number' => 'Kurir dan nomor resi wajib diisi saat menandai pesanan Dikirim (BR-05 / AC-16).',
                    ]);
                }

                $lockedOrder->update([
                    'status' => Order::STATUS_SHIPPED,
                    'courier' => $cleanCourier,
                    'tracking_number' => $cleanResi,
                    'shipped_at' => now(),
                ]);

                OrderStatusHistory::create([
                    'order_id' => $lockedOrder->id,
                    'from_status' => Order::STATUS_IN_PRODUCTION,
                    'to_status' => Order::STATUS_SHIPPED,
                    'changed_by' => $admin->id,
                    'note' => "Dikirim via {$cleanCourier} (Resi: {$cleanResi}).",
                ]);

                return;
            }

            // Target: STATUS_COMPLETED (Cadangan Admin >= 7 hari + wajib catatan — BR-05 poin 4, AC-25, AC-26)
            if (!$lockedOrder->canAdminCompleteFallback()) {
                throw ValidationException::withMessages([
                    'status' => 'Admin hanya dapat menandai Selesai sebagai cadangan apabila pesanan sudah Dikirim minimal 7 hari dan belum dikonfirmasi pelanggan (BR-05 / AC-26).',
                ]);
            }

            $cleanNote = trim((string) $note);
            if ($cleanNote === '') {
                throw ValidationException::withMessages([
                    'note' => 'Catatan konfirmasi wajib diisi saat Admin menandai pesanan Selesai (BR-05 / AC-26).',
                ]);
            }

            $lockedOrder->update(['status' => Order::STATUS_COMPLETED]);

            OrderStatusHistory::create([
                'order_id' => $lockedOrder->id,
                'from_status' => Order::STATUS_SHIPPED,
                'to_status' => Order::STATUS_COMPLETED,
                'changed_by' => $admin->id,
                'note' => $cleanNote,
            ]);
        });
    }

    public function confirmReceipt(Order $order, User $customer): void
    {
        DB::transaction(function () use ($order, $customer): void {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedOrder->user_id === $customer->id, 403);

            if ($lockedOrder->status !== Order::STATUS_SHIPPED) {
                throw ValidationException::withMessages([
                    'status' => 'Konfirmasi "Pesanan Diterima" hanya dapat dilakukan saat status pesanan adalah Dikirim.',
                ]);
            }

            $lockedOrder->update([
                'status' => Order::STATUS_COMPLETED,
            ]);

            OrderStatusHistory::create([
                'order_id' => $lockedOrder->id,
                'from_status' => Order::STATUS_SHIPPED,
                'to_status' => Order::STATUS_COMPLETED,
                'changed_by' => $customer->id,
                'note' => 'Pelanggan mengonfirmasi pesanan telah diterima.',
                'created_at' => now(),
            ]);
        });
    }

    private function releaseQuotaAndTerminate(Order $lockedOrder, string $targetStatus, ?int $actorId, string $reason): void
    {
        $batch = PoBatch::query()->whereKey($lockedOrder->po_batch_id)->lockForUpdate()->firstOrFail();
        $qty = $lockedOrder->totalQuantity();
        $batch->update(['allocated_units' => max(0, $batch->allocated_units - $qty)]);

        $prev = $lockedOrder->status;
        $lockedOrder->update([
            'status' => $targetStatus,
            'cancellation_reason' => $reason,
        ]);

        OrderStatusHistory::create([
            'order_id' => $lockedOrder->id,
            'from_status' => $prev,
            'to_status' => $targetStatus,
            'changed_by' => $actorId,
            'note' => $reason,
        ]);
    }
}
