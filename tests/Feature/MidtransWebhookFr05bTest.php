<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PoBatch;
use App\Models\Product;
use App\Models\User;
use App\Services\MidtransService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MidtransWebhookFr05bTest extends TestCase
{
    use RefreshDatabase;

    private User $siti;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        config()->set('midtrans.server_key', 'SB-Mid-server-WEBHOOK-KEY-001');
        config()->set('midtrans.signature_key', 'Mid-signature-SECRET-KEY-001');
        config()->set('midtrans.client_key', 'SB-Mid-client-WEBHOOK-KEY-001');
        config()->set('midtrans.is_production', false);
        config()->set('midtrans.core_api_url', 'https://api.sandbox.midtrans.com/v2');

        $this->siti = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
        $this->admin = User::where('email', 'admin@alaiya.id')->firstOrFail();
    }

    /**
     * @return array{0: Order, 1: Payment}
     */
    private function createOrderWithPendingPayment(int $qty = 2): array
    {
        $product = Product::with(['activeVariants', 'openBatch'])
            ->where('slug', 'alaiya-daily-voal-scarf')
            ->firstOrFail();
        $variant = $product->activeVariants->first();
        $batch = $product->openBatch;

        /** @var OrderService $orderService */
        $orderService = app(OrderService::class);

        $order = $orderService->createFromCart($this->siti, [
            'batch_id' => $batch->id,
            'items' => [
                $variant->id => [
                    'variant_id' => $variant->id,
                    'batch_id' => $batch->id,
                    'quantity' => $qty,
                ],
            ],
        ], [
            'recipient_name' => $this->siti->name,
            'recipient_phone' => $this->siti->phone ?: '081234567890',
            'shipping_address' => $this->siti->address ?: 'Jl. Gegerkalong No. 45, Bandung',
            'postal_code' => $this->siti->postal_code ?: '40153',
            'courier' => 'JNE Reguler',
        ]);

        $payment = $order->payments()->create([
            'midtrans_order_id' => "{$order->order_number}-1",
            'snap_token' => 'snap-token-wh-' . $order->id,
            'amount' => $order->total_amount,
            'status' => Payment::TX_PENDING,
            'transaction_status' => Payment::TX_PENDING,
        ]);

        return [$order, $payment];
    }

    private function signPayload(array $payload, ?string $secret = null): array
    {
        $key = $secret ?? (string) config('midtrans.signature_key');
        $payload['signature_key'] = hash(
            'sha512',
            $payload['order_id'] . $payload['status_code'] . $payload['gross_amount'] . $key
        );

        return $payload;
    }

    public function test_ac35_webhook_rejects_invalid_signature_and_tampered_amount_without_db_mutation(): void
    {
        [$order, $payment] = $this->createOrderWithPendingPayment(2);
        $gross = number_format($order->total_amount, 2, '.', '');

        // 1. Signature palsu wajib ditolak 403
        $this->postJson(route('midtrans.callback'), [
            'order_id' => $payment->midtrans_order_id,
            'status_code' => '200',
            'gross_amount' => $gross,
            'payment_type' => 'qris',
            'transaction_status' => 'settlement',
            'signature_key' => 'SIGNATURE_PALSU_12345',
        ])->assertForbidden();

        // 2. Nominal dimanipulasi meski signature dihitung untuk nominal palsu -> ditolak 400
        $tampered = $this->signPayload([
            'order_id' => $payment->midtrans_order_id,
            'status_code' => '200',
            'gross_amount' => '1000.00',
            'payment_type' => 'qris',
            'transaction_status' => 'settlement',
        ]);
        $this->postJson(route('midtrans.callback'), $tampered)->assertStatus(400);

        // 3. Payload tidak lengkap -> 400; transaksi tidak dikenal -> 404
        $this->postJson(route('midtrans.callback'), ['order_id' => $payment->midtrans_order_id])->assertStatus(400);
        $unknown = $this->signPayload([
            'order_id' => 'PO-UNKNOWN-999-1',
            'status_code' => '200',
            'gross_amount' => $gross,
            'transaction_status' => 'settlement',
        ]);
        $this->postJson(route('midtrans.callback'), $unknown)->assertNotFound();

        // Pastikan status order & payment sama sekali tidak berubah
        $this->assertEquals(Order::STATUS_WAITING_PAYMENT, $order->fresh()->status);
        $this->assertEquals(Payment::TX_PENDING, $payment->fresh()->transaction_status);
        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_ac10_and_ac23_webhook_settlement_is_idempotent_and_ignores_out_of_order_pending(): void
    {
        [$order, $payment] = $this->createOrderWithPendingPayment(2);
        $gross = number_format($order->total_amount, 2, '.', '');

        $settlementPayload = $this->signPayload([
            'order_id' => $payment->midtrans_order_id,
            'status_code' => '200',
            'gross_amount' => $gross,
            'payment_type' => 'qris',
            'transaction_id' => 'tx-wh-qris-001',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'settlement_time' => '2026-12-21 00:30:00',
        ]);

        // 1. Webhook settlement pertama -> mengubah status ke Dibayar & mencatat paid_at (WIB)
        $this->postJson(route('midtrans.callback'), $settlementPayload)
            ->assertOk()
            ->assertJson(['status' => 'ok', 'order_status' => Order::STATUS_PAID]);

        $order->refresh();
        $payment->refresh();
        $this->assertEquals(Order::STATUS_PAID, $order->status);
        $this->assertEquals('2026-12-21 00:30:00', $order->paid_at->format('Y-m-d H:i:s'));
        $this->assertEquals('qris', $payment->payment_type);
        $this->assertEquals(1, $order->histories()->where('to_status', Order::STATUS_PAID)->count());

        // 2. Webhook settlement kedua (duplikat) -> 200 OK idempoten, tidak menambah riwayat ganda
        $this->postJson(route('midtrans.callback'), $settlementPayload)
            ->assertOk()
            ->assertJson(['order_status' => Order::STATUS_PAID]);
        $this->assertEquals(1, $order->histories()->where('to_status', Order::STATUS_PAID)->count());

        // 3. Notifikasi pending yang datang terlambat (out-of-order) -> diabaikan, status tetap Dibayar
        $latePending = $this->signPayload([
            'order_id' => $payment->midtrans_order_id,
            'status_code' => '201',
            'gross_amount' => $gross,
            'payment_type' => 'qris',
            'transaction_status' => 'pending',
        ], (string) config('midtrans.server_key')); // sekaligus uji fallback server_key

        $this->postJson(route('midtrans.callback'), $latePending)
            ->assertOk()
            ->assertJson(['order_status' => Order::STATUS_PAID]);

        $this->assertEquals(Order::STATUS_PAID, $order->fresh()->status);
        $this->assertEquals(Payment::TX_SETTLEMENT, $payment->fresh()->transaction_status);

        // 4. Endpoint polling status lokal milik pemilik mengembalikan paid=true; pelanggan lain ditolak 403
        $this->actingAs($this->siti)
            ->getJson(route('orders.status', $order))
            ->assertOk()
            ->assertJson(['order_status' => Order::STATUS_PAID, 'paid' => true]);

        $rina = User::where('email', 'rina@pegawai.id')->firstOrFail();
        $this->actingAs($rina)
            ->getJson(route('orders.status', $order))
            ->assertForbidden();
    }

    public function test_ac12_webhook_expire_and_scheduler_release_quota_exactly_once_and_block_new_snap_token(): void
    {
        // Skenario A: Webhook expire datang duluan, lalu webhook expire ke-2 & scheduler po:process-lifecycle berjalan
        [$orderA, $paymentA] = $this->createOrderWithPendingPayment(3);
        $batch = $orderA->batch->fresh();
        $allocAfterCheckoutA = $batch->allocated_units;
        $orderA->update(['payment_deadline' => now()->subMinute()]);

        $expirePayloadA = $this->signPayload([
            'order_id' => $paymentA->midtrans_order_id,
            'status_code' => '407',
            'gross_amount' => number_format($orderA->total_amount, 2, '.', ''),
            'payment_type' => 'bank_transfer',
            'transaction_status' => 'expire',
        ]);

        // Expire ke-1 -> status Kedaluwarsa, kuota lepas 3 pcs tepat 1x, pelaku Sistem (changed_by null)
        $this->postJson(route('midtrans.callback'), $expirePayloadA)
            ->assertOk()
            ->assertJson(['order_status' => Order::STATUS_EXPIRED]);

        $this->assertEquals(Order::STATUS_EXPIRED, $orderA->fresh()->status);
        $this->assertEquals($allocAfterCheckoutA - 3, $batch->fresh()->allocated_units);
        $expiredHistory = $orderA->histories()->where('to_status', Order::STATUS_EXPIRED)->firstOrFail();
        $this->assertNull($expiredHistory->changed_by);

        // Expire ke-2 (duplikat) + Scheduler po:process-lifecycle -> kuota TIDAK berkurang lagi
        $this->postJson(route('midtrans.callback'), $expirePayloadA)->assertOk();
        $this->artisan('po:process-lifecycle')->assertExitCode(0);

        $this->assertEquals($allocAfterCheckoutA - 3, $batch->fresh()->allocated_units);
        $this->assertEquals(1, $orderA->histories()->where('to_status', Order::STATUS_EXPIRED)->count());

        // Permintaan Snap Token baru untuk pesanan Kedaluwarsa wajib ditolak 422 tanpa panggil Midtrans
        Http::fake();
        $this->actingAs($this->siti)->postJson(route('orders.pay', $orderA))->assertStatus(422);
        Http::assertNothingSent();

        // Skenario B: Scheduler po:process-lifecycle jalan duluan (tutup batch lewat end_at + expire order lewat 24 jam)
        [$orderB, $paymentB] = $this->createOrderWithPendingPayment(2);
        $allocBeforeSchedulerB = $batch->fresh()->allocated_units;
        $orderB->update(['payment_deadline' => now()->subHours(2)]);
        $batch->update(['end_at' => now()->subMinutes(10)]);

        $this->artisan('po:process-lifecycle')->assertExitCode(0);
        $this->artisan('po:process-lifecycle')->assertExitCode(0); // eksekusi ke-2 idempoten (AC-43)

        $this->assertEquals('closed', $batch->fresh()->status);
        $this->assertEquals(Order::STATUS_EXPIRED, $orderB->fresh()->status);
        $this->assertEquals($allocBeforeSchedulerB - 2, $batch->fresh()->allocated_units);

        // Webhook expire menyusul setelah scheduler -> tetap idempoten, kuota tidak lepas 2x
        $expirePayloadB = $this->signPayload([
            'order_id' => $paymentB->midtrans_order_id,
            'status_code' => '407',
            'gross_amount' => number_format($orderB->total_amount, 2, '.', ''),
            'payment_type' => 'qris',
            'transaction_status' => 'expire',
        ]);
        $this->postJson(route('midtrans.callback'), $expirePayloadB)->assertOk();
        $this->assertEquals($allocBeforeSchedulerB - 2, $batch->fresh()->allocated_units);
    }

    public function test_ac37_late_settlement_on_cancelled_and_expired_order_flags_anomaly_without_changing_status_or_quota(): void
    {
        [$order, $payment] = $this->createOrderWithPendingPayment(2);
        $batch = $order->batch->fresh();

        // Simulasikan pesanan sudah dibatalkan oleh Admin & kuota sudah dilepas
        app(OrderService::class)->cancelOrder($order, $this->admin, 'Dibatalkan Admin atas permintaan pelanggan.');
        $allocAfterCancel = $batch->fresh()->allocated_units;
        $this->assertEquals(Order::STATUS_CANCELLED, $order->fresh()->status);

        // Webhook settlement datang terlambat (Late Settlement)
        $lateSettlement = $this->signPayload([
            'order_id' => $payment->midtrans_order_id,
            'status_code' => '200',
            'gross_amount' => number_format($order->total_amount, 2, '.', ''),
            'payment_type' => 'bank_transfer',
            'transaction_id' => 'tx-late-001',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'settlement_time' => '2026-12-21 01:05:00',
        ]);

        // Kirim 2x untuk memastikan catatan anomali juga idempoten
        $this->postJson(route('midtrans.callback'), $lateSettlement)
            ->assertOk()
            ->assertJson(['order_status' => Order::STATUS_CANCELLED]);
        $this->postJson(route('midtrans.callback'), $lateSettlement)->assertOk();

        // Status pesanan TETAP Dibatalkan & kuota batch TIDAK berubah
        $this->assertEquals(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertEquals($allocAfterCancel, $batch->fresh()->allocated_units);

        // Pembayaran dicatat dengan flag is_late_settlement = true + 1 log riwayat anomali
        $payment->refresh();
        $this->assertTrue($payment->is_late_settlement);
        $this->assertEquals(Payment::TX_SETTLEMENT, $payment->transaction_status);
        $this->assertEquals(1, $order->histories()->where('note', 'like', '%Late Settlement%')->count());
    }

    public function test_ac11_webhook_deny_preserves_quota_and_old_attempt_expire_does_not_overwrite_paid_order(): void
    {
        [$order, $payment1] = $this->createOrderWithPendingPayment(2);
        $allocAfterCheckout = $order->batch->fresh()->allocated_units;

        // Attempt #1 kena deny via webhook -> order tetap menunggu_pembayaran, kuota tetap terjaga 1x
        $deny1 = $this->signPayload([
            'order_id' => $payment1->midtrans_order_id,
            'status_code' => '202',
            'gross_amount' => number_format($order->total_amount, 2, '.', ''),
            'payment_type' => 'credit_card',
            'transaction_status' => 'deny',
            'status_message' => 'Transaksi ditolak bank.',
        ]);
        $this->postJson(route('midtrans.callback'), $deny1)->assertOk();

        $this->assertEquals(Order::STATUS_WAITING_PAYMENT, $order->fresh()->status);
        $this->assertEquals($allocAfterCheckout, $order->batch->fresh()->allocated_units);

        // Attempt #2 dibuat & berhasil settlement
        $payment2 = $order->payments()->create([
            'midtrans_order_id' => "{$order->order_number}-2",
            'snap_token' => 'snap-token-retry-2',
            'amount' => $order->total_amount,
            'status' => Payment::TX_PENDING,
            'transaction_status' => Payment::TX_PENDING,
        ]);

        $settle2 = $this->signPayload([
            'order_id' => $payment2->midtrans_order_id,
            'status_code' => '200',
            'gross_amount' => number_format($order->total_amount, 2, '.', ''),
            'payment_type' => 'qris',
            'transaction_status' => 'settlement',
        ]);
        $this->postJson(route('midtrans.callback'), $settle2)->assertOk();
        $this->assertEquals(Order::STATUS_PAID, $order->fresh()->status);

        // Jika webhook expire dari attempt #1 telat datang, status Dibayar & kuota TIDAK boleh tersentuh
        $expire1 = $this->signPayload([
            'order_id' => $payment1->midtrans_order_id,
            'status_code' => '407',
            'gross_amount' => number_format($order->total_amount, 2, '.', ''),
            'payment_type' => 'credit_card',
            'transaction_status' => 'expire',
        ]);
        $this->postJson(route('midtrans.callback'), $expire1)->assertOk();

        $this->assertEquals(Order::STATUS_PAID, $order->fresh()->status);
        $this->assertEquals($allocAfterCheckout, $order->batch->fresh()->allocated_units);
    }

    public function test_br09_and_ac28_cancel_transaction_contract_for_admin_order_cancellation(): void
    {
        /** @var MidtransService $service */
        $service = app(MidtransService::class);

        // 1. Midtrans Cancel API berhasil (200)
        [$order1, $pay1] = $this->createOrderWithPendingPayment(1);
        // 2. Midtrans Cancel API 404 (belum pilih kanal di Snap) -> aman dibatalkan
        [$order2, $pay2] = $this->createOrderWithPendingPayment(1);
        // 3. AC-28: Midtrans Cancel API ditolak 412 karena ternyata sudah settlement!
        [$order3, $pay3] = $this->createOrderWithPendingPayment(1);

        Http::fake([
            "https://api.sandbox.midtrans.com/v2/{$pay1->midtrans_order_id}/cancel" => Http::response([
                'status_code' => '200',
                'transaction_status' => 'cancel',
                'order_id' => $pay1->midtrans_order_id,
            ], 200),
            "https://api.sandbox.midtrans.com/v2/{$pay2->midtrans_order_id}/cancel" => Http::response([
                'status_code' => '404',
                'status_message' => "Transaction doesn't exist.",
            ], 404),
            "https://api.sandbox.midtrans.com/v2/{$pay3->midtrans_order_id}/cancel" => Http::response([
                'status_code' => '412',
                'status_message' => 'Merchant cannot modify the status of the transaction',
            ], 412),
            "https://api.sandbox.midtrans.com/v2/{$pay3->midtrans_order_id}/status" => Http::response([
                'status_code' => '200',
                'order_id' => $pay3->midtrans_order_id,
                'gross_amount' => number_format($order3->total_amount, 2, '.', ''),
                'payment_type' => 'bank_transfer',
                'transaction_status' => 'settlement',
                'fraud_status' => 'accept',
                'settlement_time' => '2026-12-21 00:40:00',
            ], 200),
        ]);

        $res1 = $service->cancelTransaction($order1, $this->admin);
        $this->assertTrue($res1['cancelled']);
        $this->assertFalse($res1['already_settled']);
        $this->assertEquals(Payment::TX_CANCEL, $pay1->fresh()->transaction_status);

        $res2 = $service->cancelTransaction($order2, $this->admin);
        $this->assertTrue($res2['cancelled']);
        $this->assertFalse($res2['already_settled']);

        $res3 = $service->cancelTransaction($order3, $this->admin);
        $this->assertFalse($res3['cancelled']);
        $this->assertTrue($res3['already_settled']);
        $this->assertEquals(Order::STATUS_PAID, $order3->fresh()->status);
    }
}
