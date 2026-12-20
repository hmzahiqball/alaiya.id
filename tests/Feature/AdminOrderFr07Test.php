<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PoBatch;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminOrderFr07Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $siti;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        config()->set('midtrans.server_key', 'SB-Mid-server-ADMIN-TEST-001');
        config()->set('midtrans.client_key', 'SB-Mid-client-ADMIN-TEST-001');
        config()->set('midtrans.core_api_url', 'https://api.sandbox.midtrans.com/v2');

        $this->admin = User::where('email', 'admin@alaiya.id')->firstOrFail();
        $this->siti = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
    }

    private function createOrderOnBatch(PoBatch $batch, string $colorName, int $qty, string $status): Order
    {
        $product = Product::with('variants')->findOrFail($batch->product_id);
        $variant = $product->variants->firstWhere('color_name', $colorName) ?? $product->variants->first();
        $seq = (int) Order::max('id') + 1;

        $order = Order::create([
            'order_number' => 'PO-T11-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT),
            'user_id' => $this->siti->id,
            'po_batch_id' => $batch->id,
            'recipient_name' => $this->siti->name,
            'recipient_phone' => '081234567890',
            'shipping_address' => 'Jl. Gegerkalong Hilir No. 45, Bandung',
            'postal_code' => '40153',
            'courier' => 'JNE Reguler',
            'shipping_cost' => 12000,
            'subtotal' => $product->price * $qty,
            'total_amount' => ($product->price * $qty) + 12000,
            'payment_deadline' => now()->addHours(20),
            'paid_at' => $status === Order::STATUS_PAID ? now()->subHour() : null,
            'status' => $status,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'product_name_snapshot' => $product->name,
            'variant_name_snapshot' => $variant->color_name,
            'unit_price' => $product->price,
            'quantity' => $qty,
            'line_total' => $product->price * $qty,
        ]);

        return $order;
    }

    public function test_ac15_batch_production_moves_paid_orders_shows_paid_recap_and_records_shipping_with_shipped_at(): void
    {
        $batch = PoBatch::where('batch_code', 'PO-12-VOAL')->firstOrFail();
        // Bersihkan pesanan seeder pada batch ini agar skenario data uji AC-15 presisi
        Order::where('po_batch_id', $batch->id)->delete();
        $batch->update(['status' => 'closed', 'allocated_units' => 4]);

        $paid1 = $this->createOrderOnBatch($batch, 'Sage Green', 2, Order::STATUS_PAID);
        $paid2 = $this->createOrderOnBatch($batch, 'Dusty Rose', 1, Order::STATUS_PAID);
        $paid3 = $this->createOrderOnBatch($batch, 'Navy', 1, Order::STATUS_PAID);
        $expired = $this->createOrderOnBatch($batch, 'Charcoal', 3, Order::STATUS_EXPIRED);

        // 1. Rekap produksi hanya menghitung 4 pcs dari pesanan Dibayar (Charcoal 3 pcs Kedaluwarsa tidak ikut)
        $this->actingAs($this->admin)
            ->get(route('admin.orders.index', ['batch_id' => $batch->id]))
            ->assertOk()
            ->assertSee('Total Unit Produksi Valid:')
            ->assertSee('4 pcs')
            ->assertSee('Sage Green:')
            ->assertDontSee('Charcoal:');

        // 2. Mulai Produksi Batch memindahkan ketiga pesanan Dibayar ke Diproduksi sekaligus
        $this->actingAs($this->admin)
            ->post(route('admin.batches.start-production', $batch))
            ->assertRedirect(route('admin.orders.index', ['batch_id' => $batch->id]))
            ->assertSessionHas('success');

        foreach ([$paid1, $paid2, $paid3] as $o) {
            $this->assertSame(Order::STATUS_IN_PRODUCTION, $o->fresh()->status);
            $hist = $o->histories()->where('to_status', Order::STATUS_IN_PRODUCTION)->first();
            $this->assertNotNull($hist);
            $this->assertSame($this->admin->id, $hist->changed_by);
        }
        $this->assertSame(Order::STATUS_EXPIRED, $expired->fresh()->status);

        // 3. Input kurir + resi pada 1 pesanan -> Dikirim + shipped_at tercatat + riwayat pelaku Admin
        $this->actingAs($this->admin)
            ->post(route('admin.orders.advance', $paid1), [
                'target_status' => Order::STATUS_SHIPPED,
                'courier' => 'JNE Reguler',
                'tracking_number' => 'JP1234567890',
            ])
            ->assertRedirect(route('admin.orders.index', ['order_id' => $paid1->id]))
            ->assertSessionHas('success');

        $paid1->refresh();
        $this->assertSame(Order::STATUS_SHIPPED, $paid1->status);
        $this->assertSame('JNE Reguler', $paid1->courier);
        $this->assertSame('JP1234567890', $paid1->tracking_number);
        $this->assertNotNull($paid1->shipped_at);
        $this->assertSame(
            $this->admin->id,
            $paid1->histories()->where('to_status', Order::STATUS_SHIPPED)->firstOrFail()->changed_by
        );
    }

    public function test_ac16_rejects_production_when_gate_closed_missing_resi_or_skip_and_backward_transitions(): void
    {
        $batch = PoBatch::where('batch_code', 'PO-12-VOAL')->firstOrFail();
        Order::where('po_batch_id', $batch->id)->delete();
        $batch->update(['status' => 'open']);

        $paidOrder = $this->createOrderOnBatch($batch, 'Sage Green', 2, Order::STATUS_PAID);

        // 1a. Batch masih Terbuka -> ditolak
        $this->actingAs($this->admin)
            ->post(route('admin.batches.start-production', $batch))
            ->assertSessionHasErrors('batch');
        $this->assertSame(Order::STATUS_PAID, $paidOrder->fresh()->status);

        // 1b. Batch sudah Ditutup tapi masih ada 1 pesanan Menunggu Pembayaran -> ditolak
        $batch->update(['status' => 'closed']);
        $pendingOrder = $this->createOrderOnBatch($batch, 'Navy', 1, Order::STATUS_WAITING_PAYMENT);

        $this->actingAs($this->admin)
            ->post(route('admin.batches.start-production', $batch))
            ->assertSessionHasErrors('batch');
        $this->assertSame(Order::STATUS_PAID, $paidOrder->fresh()->status);

        // 3a. Lompat status Dibayar -> Dikirim -> ditolak & riwayat tidak bertambah
        $histBeforeSkip = $paidOrder->histories()->count();
        $this->actingAs($this->admin)
            ->post(route('admin.orders.advance', $paidOrder), [
                'target_status' => Order::STATUS_SHIPPED,
                'courier' => 'JNE',
                'tracking_number' => 'RESI-LOMPAT',
            ])
            ->assertSessionHasErrors('status');
        $this->assertSame(Order::STATUS_PAID, $paidOrder->fresh()->status);
        $this->assertSame($histBeforeSkip, $paidOrder->histories()->count());

        // Pindahkan secara sah ke Diproduksi setelah pending tidak ada
        $pendingOrder->delete();
        $this->actingAs($this->admin)->post(route('admin.batches.start-production', $batch));
        $this->assertSame(Order::STATUS_IN_PRODUCTION, $paidOrder->fresh()->status);

        // 2. Tandai Dikirim tanpa nomor resi atau tanpa kurir -> ditolak
        $histBeforeNoResi = $paidOrder->histories()->count();
        $this->actingAs($this->admin)
            ->post(route('admin.orders.advance', $paidOrder), [
                'target_status' => Order::STATUS_SHIPPED,
                'courier' => 'JNE Reguler',
                'tracking_number' => '',
            ])
            ->assertSessionHasErrors('tracking_number');
        $this->assertSame(Order::STATUS_IN_PRODUCTION, $paidOrder->fresh()->status);
        $this->assertSame($histBeforeNoResi, $paidOrder->histories()->count());

        // 3b. Mundurkan status Diproduksi -> Dibayar -> ditolak
        $this->actingAs($this->admin)
            ->post(route('admin.orders.advance', $paidOrder), [
                'target_status' => Order::STATUS_PAID,
            ])
            ->assertSessionHasErrors('status');
        $this->assertSame(Order::STATUS_IN_PRODUCTION, $paidOrder->fresh()->status);
    }

    public function test_ac17_admin_cancels_pending_midtrans_order_releases_quota_once_and_rejects_second_cancel(): void
    {
        $batch = PoBatch::where('batch_code', 'PO-12-VOAL')->firstOrFail();
        $batch->update(['quota_total' => 100, 'allocated_units' => 35]);

        $order = $this->createOrderOnBatch($batch, 'Sage Green', 2, Order::STATUS_WAITING_PAYMENT);
        $payment = $order->payments()->create([
            'midtrans_order_id' => "{$order->order_number}-1",
            'snap_token' => 'snap-token-ac17',
            'amount' => $order->total_amount,
            'status' => Payment::TX_PENDING,
            'transaction_status' => Payment::TX_PENDING,
        ]);

        Http::fake([
            "https://api.sandbox.midtrans.com/v2/{$payment->midtrans_order_id}/cancel" => Http::response([
                'status_code' => '200',
                'transaction_status' => 'cancel',
                'order_id' => $payment->midtrans_order_id,
            ], 200),
        ]);

        // Pembatalan pertama berhasil: sisa kuota 65 -> 67 (allocated 35 -> 33)
        $this->actingAs($this->admin)
            ->post(route('admin.orders.cancel', $order), [
                'reason' => 'Pelanggan meminta ganti varian sebelum membayar.',
            ])
            ->assertRedirect(route('admin.orders.index', ['order_id' => $order->id]))
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame(Order::STATUS_CANCELLED, $order->status);
        $this->assertSame(67, $batch->fresh()->remainingQuota());
        $this->assertSame(Payment::TX_CANCEL, $payment->fresh()->transaction_status);

        // Alasan pembatalan terlihat di halaman tracking pelanggan
        $this->actingAs($this->siti)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Pelanggan meminta ganti varian sebelum membayar.');

        // Pembatalan kedua ditolak & kuota tetap 67 (tidak bertambah lagi)
        $this->actingAs($this->admin)
            ->post(route('admin.orders.cancel', $order), [
                'reason' => 'Percobaan batal kedua.',
            ])
            ->assertSessionHasErrors('status');

        $this->assertSame(67, $batch->fresh()->remainingQuota());
        Http::assertSentCount(1);
    }

    public function test_ac25_and_ac26_admin_fallback_complete_requires_at_least_7_days_and_mandatory_note(): void
    {
        $batch = PoBatch::where('batch_code', 'PO-12-VOAL')->firstOrFail();

        $shipped3Days = $this->createOrderOnBatch($batch, 'Sage Green', 1, Order::STATUS_SHIPPED);
        $shipped3Days->update(['tracking_number' => 'JNE-3HARI', 'shipped_at' => now()->subDays(3)]);

        $shipped8Days = $this->createOrderOnBatch($batch, 'Dusty Rose', 1, Order::STATUS_SHIPPED);
        $shipped8Days->update(['tracking_number' => 'JNE-8HARI', 'shipped_at' => now()->subDays(8)]);

        // AC-26 (1): Baru 3 hari Dikirim -> ditolak
        $hist3Before = $shipped3Days->histories()->count();
        $this->actingAs($this->admin)
            ->post(route('admin.orders.advance', $shipped3Days), [
                'target_status' => Order::STATUS_COMPLETED,
                'note' => 'Coba selesaikan terlalu cepat',
            ])
            ->assertSessionHasErrors('status');
        $this->assertSame(Order::STATUS_SHIPPED, $shipped3Days->fresh()->status);
        $this->assertSame($hist3Before, $shipped3Days->histories()->count());

        // AC-26 (2): Sudah 8 hari Dikirim tetapi tanpa catatan -> ditolak
        $hist8Before = $shipped8Days->histories()->count();
        $this->actingAs($this->admin)
            ->post(route('admin.orders.advance', $shipped8Days), [
                'target_status' => Order::STATUS_COMPLETED,
                'note' => '   ',
            ])
            ->assertSessionHasErrors('note');
        $this->assertSame(Order::STATUS_SHIPPED, $shipped8Days->fresh()->status);
        $this->assertSame($hist8Before, $shipped8Days->histories()->count());

        // AC-25: Sudah 8 hari Dikirim + catatan wajib -> Selesai, riwayat pelaku Admin, terlihat di tracking pelanggan
        $this->actingAs($this->admin)
            ->post(route('admin.orders.advance', $shipped8Days), [
                'target_status' => Order::STATUS_COMPLETED,
                'note' => 'Konfirmasi penerimaan via WhatsApp',
            ])
            ->assertRedirect(route('admin.orders.index', ['order_id' => $shipped8Days->id]))
            ->assertSessionHas('success');

        $shipped8Days->refresh();
        $this->assertSame(Order::STATUS_COMPLETED, $shipped8Days->status);
        $completedHist = $shipped8Days->histories()->where('to_status', Order::STATUS_COMPLETED)->firstOrFail();
        $this->assertSame($this->admin->id, $completedHist->changed_by);
        $this->assertSame('Konfirmasi penerimaan via WhatsApp', $completedHist->note);

        $this->actingAs($this->siti)
            ->get(route('orders.show', $shipped8Days))
            ->assertOk()
            ->assertSee('Konfirmasi penerimaan via WhatsApp')
            ->assertSee($this->admin->name . ' (Admin)');
    }

    public function test_ac27_rejects_cancel_without_reason_and_rejects_cancelling_paid_orders_without_calling_midtrans(): void
    {
        Http::fake();

        $batch = PoBatch::where('batch_code', 'PO-12-VOAL')->firstOrFail();
        $allocBefore = $batch->allocated_units;

        $pending = $this->createOrderOnBatch($batch, 'Sage Green', 1, Order::STATUS_WAITING_PAYMENT);
        $paid = $this->createOrderOnBatch($batch, 'Dusty Rose', 1, Order::STATUS_PAID);
        $inProd = $this->createOrderOnBatch($batch, 'Navy', 1, Order::STATUS_IN_PRODUCTION);
        $shipped = $this->createOrderOnBatch($batch, 'Charcoal', 1, Order::STATUS_SHIPPED);

        // AC-27 (1): Batal pesanan Menunggu Pembayaran tanpa alasan -> ditolak
        $this->actingAs($this->admin)
            ->post(route('admin.orders.cancel', $pending), ['reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->assertSame(Order::STATUS_WAITING_PAYMENT, $pending->fresh()->status);

        // AC-27 (2): Batal pesanan Dibayar, Diproduksi, atau Dikirim -> ditolak menunggu kebijakan owner
        foreach ([$paid, $inProd, $shipped] as $protectedOrder) {
            $expectedStatus = $protectedOrder->status;
            $histBefore = $protectedOrder->histories()->count();

            $this->actingAs($this->admin)
                ->post(route('admin.orders.cancel', $protectedOrder), ['reason' => 'Coba batalkan pesanan lunas'])
                ->assertSessionHasErrors('status');

            $this->assertSame($expectedStatus, $protectedOrder->fresh()->status);
            $this->assertSame($histBefore, $protectedOrder->histories()->count());
        }

        $this->assertSame($allocBefore, $batch->fresh()->allocated_units);
        Http::assertNothingSent();
    }

    public function test_ac28_rejects_cancel_when_midtrans_already_settled_and_transitions_order_to_paid(): void
    {
        $batch = PoBatch::where('batch_code', 'PO-12-VOAL')->firstOrFail();
        $allocBefore = $batch->allocated_units;

        $order = $this->createOrderOnBatch($batch, 'Sage Green', 2, Order::STATUS_WAITING_PAYMENT);
        $payment = $order->payments()->create([
            'midtrans_order_id' => "{$order->order_number}-1",
            'snap_token' => 'snap-token-ac28',
            'amount' => $order->total_amount,
            'status' => Payment::TX_PENDING,
            'transaction_status' => Payment::TX_PENDING,
        ]);

        Http::fake([
            "https://api.sandbox.midtrans.com/v2/{$payment->midtrans_order_id}/cancel" => Http::response([
                'status_code' => '412',
                'status_message' => 'Merchant cannot modify the status of the transaction',
            ], 412),
            "https://api.sandbox.midtrans.com/v2/{$payment->midtrans_order_id}/status" => Http::response([
                'status_code' => '200',
                'order_id' => $payment->midtrans_order_id,
                'gross_amount' => number_format($order->total_amount, 2, '.', ''),
                'payment_type' => 'qris',
                'transaction_status' => 'settlement',
                'fraud_status' => 'accept',
                'settlement_time' => '2026-12-21 01:40:00',
            ], 200),
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.orders.cancel', $order), [
                'reason' => 'Admin mengira belum dibayar.',
            ])
            ->assertSessionHasErrors('status');

        // Pembatalan ditolak, status menjadi Dibayar, dan kuota tetap tercadangkan
        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
        $this->assertSame($allocBefore, $batch->fresh()->allocated_units);
    }
}