<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MidtransSnapFr05aTest extends TestCase
{
    use RefreshDatabase;

    private User $siti;

    private User $rina;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        config()->set('midtrans.server_key', 'SB-Mid-server-TEST-KEY-001');
        config()->set('midtrans.client_key', 'SB-Mid-client-TEST-KEY-001');
        config()->set('midtrans.is_production', false);
        config()->set('midtrans.snap_url', 'https://app.sandbox.midtrans.com/snap/v1/transactions');
        config()->set('midtrans.core_api_url', 'https://api.sandbox.midtrans.com/v2');

        $this->siti = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
        $this->rina = User::where('email', 'rina@pegawai.id')->firstOrFail();
    }

    private function createWaitingPaymentOrder(User $customer, int $qty = 2): Order
    {
        $product = Product::with(['activeVariants', 'openBatch'])
            ->where('slug', 'alaiya-daily-voal-scarf')
            ->firstOrFail();
        $variant = $product->activeVariants->first();
        $batch = $product->openBatch;

        /** @var OrderService $orderService */
        $orderService = app(OrderService::class);

        return $orderService->createFromCart($customer, [
            'batch_id' => $batch->id,
            'items' => [
                $variant->id => [
                    'variant_id' => $variant->id,
                    'batch_id' => $batch->id,
                    'quantity' => $qty,
                ],
            ],
        ], [
            'recipient_name' => $customer->name,
            'recipient_phone' => $customer->phone ?: '081234567890',
            'shipping_address' => $customer->address ?: 'Jl. Gegerkalong No. 45, Bandung',
            'postal_code' => $customer->postal_code ?: '40153',
            'courier' => 'JNE Reguler',
        ]);
    }

    public function test_ac10_create_snap_token_sends_exact_snapshot_amount_and_renders_midtrans_ui(): void
    {
        $order = $this->createWaitingPaymentOrder($this->siti, 2);

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-ac10-xyz',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-ac10-xyz',
            ], 201),
        ]);

        // Halaman detail pesanan menampilkan tombol Midtrans Demo & Snap.js
        $this->actingAs($this->siti)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Bayar Sekarang (Midtrans Demo)')
            ->assertSee('Cek Status Pembayaran')
            ->assertSee('SB-Mid-client-TEST-KEY-001');

        // Request generate Snap Token
        $response = $this->actingAs($this->siti)
            ->postJson(route('orders.pay', $order))
            ->assertOk()
            ->assertJson([
                'snap_token' => 'snap-token-ac10-xyz',
                'gross_amount' => $order->total_amount,
                'reused' => false,
            ]);

        $generatedMidtransId = (string) $response->json('midtrans_order_id');
        $this->assertMatchesRegularExpression('/^' . preg_quote($order->order_number, '/') . '-1-[A-Z0-9]{6,14}$/', $generatedMidtransId);
        $this->assertLessThanOrEqual(50, strlen($generatedMidtransId));
        $this->assertNotEmpty($response->json('redirect_url'));

        // Pastikan payload yang dikirim ke Midtrans memakai gross_amount snapshot persis (BR-04 & BR-06)
        Http::assertSent(function (HttpClientRequest $req) use ($order, $generatedMidtransId): bool {
            $data = $req->data();
            $itemSum = collect($data['item_details'] ?? [])
                ->sum(fn ($item) => ((int) $item['price']) * ((int) $item['quantity']));

            return $req->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
                && ($data['transaction_details']['order_id'] ?? null) === $generatedMidtransId
                && (int) ($data['transaction_details']['gross_amount'] ?? 0) === (int) $order->total_amount
                && $itemSum === (int) $order->total_amount
                && isset($data['expiry']['duration']) && $data['expiry']['duration'] >= 1;
        });

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'midtrans_order_id' => $generatedMidtransId,
            'snap_token' => 'snap-token-ac10-xyz',
            'amount' => $order->total_amount,
            'status' => 'pending',
            'transaction_status' => 'pending',
        ]);
    }

    public function test_ac22_repeated_pay_clicks_reuse_pending_snap_token_without_duplicate_api_calls(): void
    {
        $order = $this->createWaitingPaymentOrder($this->siti, 1);

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-reusable-001',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-reusable-001',
            ], 201),
        ]);

        // Klik pertama membuat transaksi & menyimpan token
        $first = $this->actingAs($this->siti)
            ->postJson(route('orders.pay', $order))
            ->assertOk()
            ->assertJson([
                'snap_token' => 'snap-token-reusable-001',
                'reused' => false,
            ]);

        $firstMidtransId = (string) $first->json('midtrans_order_id');
        $this->assertStringStartsWith("{$order->order_number}-1-", $firstMidtransId);

        // Klik kedua saat masih pending wajib reuse token & midtrans_order_id yang sama tanpa memanggil API Midtrans lagi
        $this->actingAs($this->siti)
            ->postJson(route('orders.pay', $order))
            ->assertOk()
            ->assertJson([
                'snap_token' => 'snap-token-reusable-001',
                'midtrans_order_id' => $firstMidtransId,
                'reused' => true,
            ]);

        Http::assertSentCount(1);
        $this->assertEquals(1, Payment::where('order_id', $order->id)->count());
    }

    public function test_ac11_retry_after_deny_creates_second_attempt_and_settles_without_double_quota(): void
    {
        $order = $this->createWaitingPaymentOrder($this->siti, 2);
        $allocatedAfterCheckout = $order->batch->fresh()->allocated_units;

        $attemptCounter = 0;

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::sequence()
                ->push(['token' => 'snap-attempt-1', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/1'], 201)
                ->push(['token' => 'snap-attempt-2', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/2'], 201),
            'https://api.sandbox.midtrans.com/v2/*/status' => function (HttpClientRequest $req) use ($order, &$attemptCounter) {
                $attemptCounter++;
                preg_match('#/v2/([^/]+)/status$#', $req->url(), $m);
                $txOrderId = urldecode($m[1] ?? '');

                if ($attemptCounter === 1) {
                    return Http::response([
                        'status_code' => '202',
                        'order_id' => $txOrderId,
                        'gross_amount' => number_format($order->total_amount, 2, '.', ''),
                        'payment_type' => 'credit_card',
                        'transaction_status' => 'deny',
                        'fraud_status' => 'deny',
                        'status_message' => 'Transaksi ditolak oleh bank penerbit.',
                    ], 200);
                }

                return Http::response([
                    'status_code' => '200',
                    'order_id' => $txOrderId,
                    'gross_amount' => number_format($order->total_amount, 2, '.', ''),
                    'payment_type' => 'bank_transfer',
                    'transaction_id' => 'tx-midtrans-retry-2',
                    'transaction_status' => 'settlement',
                    'fraud_status' => 'accept',
                    'settlement_time' => '2026-12-20 15:20:00',
                ], 200);
            },
        ]);

        // 1. Percobaan pertama dibuat lalu gagal (deny)
        $pay1Res = $this->actingAs($this->siti)
            ->postJson(route('orders.pay', $order))
            ->assertOk()
            ->assertJson(['snap_token' => 'snap-attempt-1']);

        $midtransId1 = (string) $pay1Res->json('midtrans_order_id');
        $this->assertStringStartsWith("{$order->order_number}-1-", $midtransId1);

        $this->actingAs($this->siti)
            ->postJson(route('orders.sync-payment', $order))
            ->assertOk()
            ->assertJson(['paid' => false, 'transaction_status' => 'deny']);

        // Order tetap Menunggu Pembayaran dengan kuota yang sama
        $this->assertEquals(Order::STATUS_WAITING_PAYMENT, $order->fresh()->status);
        $this->assertEquals($allocatedAfterCheckout, $order->batch->fresh()->allocated_units);

        // UI menampilkan tombol Bayar Ulang
        $this->actingAs($this->siti)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Bayar Ulang via Midtrans Demo')
            ->assertSee('Transaksi ditolak oleh bank penerbit.');

        // 2. Percobaan kedua memakai ID unik {order_number}-2-{suffix} dan berhasil settlement
        $pay2Res = $this->actingAs($this->siti)
            ->postJson(route('orders.pay', $order))
            ->assertOk()
            ->assertJson(['snap_token' => 'snap-attempt-2', 'reused' => false]);

        $midtransId2 = (string) $pay2Res->json('midtrans_order_id');
        $this->assertStringStartsWith("{$order->order_number}-2-", $midtransId2);
        $this->assertNotEquals($midtransId1, $midtransId2);

        $this->actingAs($this->siti)
            ->postJson(route('orders.sync-payment', $order))
            ->assertOk()
            ->assertJson(['paid' => true, 'order_status' => Order::STATUS_PAID]);

        $order->refresh();
        $this->assertEquals(Order::STATUS_PAID, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertEquals($allocatedAfterCheckout, $order->batch->fresh()->allocated_units);
        $this->assertEquals(2, Payment::where('order_id', $order->id)->count());
    }

    public function test_create_snap_token_auto_retries_with_new_unique_order_id_when_midtrans_returns_order_id_already_taken(): void
    {
        $order = $this->createWaitingPaymentOrder($this->siti, 1);
        $sentOrderIds = [];

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => function (HttpClientRequest $req) use (&$sentOrderIds) {
                $sentOrderIds[] = (string) ($req->data()['transaction_details']['order_id'] ?? '');

                if (count($sentOrderIds) === 1) {
                    return Http::response([
                        'error_messages' => ['transaction_details.order_id has already been taken'],
                    ], 400);
                }

                return Http::response([
                    'token' => 'snap-token-after-collision-retry',
                    'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/retry-ok',
                ], 201);
            },
        ]);

        $res = $this->actingAs($this->siti)
            ->postJson(route('orders.pay', $order))
            ->assertOk()
            ->assertJson([
                'snap_token' => 'snap-token-after-collision-retry',
                'reused' => false,
            ]);

        $this->assertCount(2, $sentOrderIds);
        $this->assertNotEquals($sentOrderIds[0], $sentOrderIds[1]);
        $this->assertEquals($sentOrderIds[1], $res->json('midtrans_order_id'));
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'midtrans_order_id' => $sentOrderIds[1],
            'snap_token' => 'snap-token-after-collision-retry',
        ]);
    }

    public function test_ac36_cross_account_returns_403_and_invalid_status_or_expired_returns_422_without_api_call(): void
    {
        Http::fake();

        $sitiOrder = $this->createWaitingPaymentOrder($this->siti, 1);

        // Guest diarahkan ke login
        $this->post(route('orders.pay', $sitiOrder))->assertRedirect(route('login'));
        $this->post(route('orders.sync-payment', $sitiOrder))->assertRedirect(route('login'));

        // Pelanggan lain (Rina) ditolak 403
        $this->actingAs($this->rina)->postJson(route('orders.pay', $sitiOrder))->assertForbidden();
        $this->actingAs($this->rina)->postJson(route('orders.sync-payment', $sitiOrder))->assertForbidden();

        // Pesanan sudah Dibayar -> ditolak 422 tanpa memanggil Midtrans API
        $paidOrder = Order::where('order_number', 'PO-2026-002')->firstOrFail(); // milik Rina, status dibayar
        $this->actingAs($this->rina)->postJson(route('orders.pay', $paidOrder))->assertStatus(422);
        $this->actingAs($this->rina)->postJson(route('orders.sync-payment', $paidOrder))->assertStatus(422);

        // Pesanan melewati payment_deadline -> pembuatan Snap Token ditolak 422 tanpa memanggil Midtrans API
        $sitiOrder->update(['payment_deadline' => now()->subMinute()]);
        $this->actingAs($this->siti)->postJson(route('orders.pay', $sitiOrder))->assertStatus(422);

        // Pesanan Dibatalkan / Kedaluwarsa -> ditolak 422
        $sitiOrder->update(['status' => Order::STATUS_CANCELLED]);
        $this->actingAs($this->siti)->postJson(route('orders.pay', $sitiOrder))->assertStatus(422);
        $this->actingAs($this->siti)->postJson(route('orders.sync-payment', $sitiOrder))->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_ac38_manual_sync_verifies_settlement_capture_amount_mismatch_404_and_expire(): void
    {
        // Kasus 1: Settlement via QRIS + mencatat paid_at (WIB) & riwayat status
        $order1 = $this->createWaitingPaymentOrder($this->siti, 2);
        $pay1 = $order1->payments()->create([
            'midtrans_order_id' => "{$order1->order_number}-1",
            'snap_token' => 'snap-sync-1',
            'amount' => $order1->total_amount,
            'status' => 'pending',
            'transaction_status' => 'pending',
        ]);

        // Kasus 2: Capture + fraud_status accept
        $order2 = $this->createWaitingPaymentOrder($this->siti, 1);
        $pay2 = $order2->payments()->create([
            'midtrans_order_id' => "{$order2->order_number}-1",
            'snap_token' => 'snap-sync-2',
            'amount' => $order2->total_amount,
            'status' => 'pending',
            'transaction_status' => 'pending',
        ]);

        // Kasus 3: Nominal gross_amount tidak cocok -> wajib ditolak 422
        $order3 = $this->createWaitingPaymentOrder($this->siti, 1);
        $pay3 = $order3->payments()->create([
            'midtrans_order_id' => "{$order3->order_number}-1",
            'snap_token' => 'snap-sync-3',
            'amount' => $order3->total_amount,
            'status' => 'pending',
            'transaction_status' => 'pending',
        ]);

        // Kasus 4: Midtrans 404 (belum pilih kanal bayar) -> ramah tanpa error 500
        $order4 = $this->createWaitingPaymentOrder($this->siti, 1);
        $pay4 = $order4->payments()->create([
            'midtrans_order_id' => "{$order4->order_number}-1",
            'snap_token' => 'snap-sync-4',
            'amount' => $order4->total_amount,
            'status' => 'pending',
            'transaction_status' => 'pending',
        ]);

        // Kasus 5: Expire setelah tenggat 24 jam -> status Kedaluwarsa & kuota dilepas tepat 1x
        $order5 = $this->createWaitingPaymentOrder($this->siti, 3);
        $order5->update(['payment_deadline' => now()->subMinutes(5)]);
        $pay5 = $order5->payments()->create([
            'midtrans_order_id' => "{$order5->order_number}-1",
            'snap_token' => 'snap-sync-5',
            'amount' => $order5->total_amount,
            'status' => 'pending',
            'transaction_status' => 'pending',
        ]);
        $allocBeforeExpire = $order5->batch->fresh()->allocated_units;

        Http::fake([
            "https://api.sandbox.midtrans.com/v2/{$pay1->midtrans_order_id}/status" => Http::response([
                'status_code' => '200',
                'order_id' => $pay1->midtrans_order_id,
                'gross_amount' => number_format($order1->total_amount, 2, '.', ''),
                'payment_type' => 'qris',
                'transaction_id' => 'tx-qris-101',
                'transaction_status' => 'settlement',
                'fraud_status' => 'accept',
                'settlement_time' => '2026-12-20 16:45:00',
            ], 200),
            "https://api.sandbox.midtrans.com/v2/{$pay2->midtrans_order_id}/status" => Http::response([
                'status_code' => '200',
                'order_id' => $pay2->midtrans_order_id,
                'gross_amount' => number_format($order2->total_amount, 2, '.', ''),
                'payment_type' => 'credit_card',
                'transaction_id' => 'tx-cc-202',
                'transaction_status' => 'capture',
                'fraud_status' => 'accept',
                'transaction_time' => '2026-12-20 16:50:00',
            ], 200),
            "https://api.sandbox.midtrans.com/v2/{$pay3->midtrans_order_id}/status" => Http::response([
                'status_code' => '200',
                'order_id' => $pay3->midtrans_order_id,
                'gross_amount' => '1000.00',
                'payment_type' => 'qris',
                'transaction_status' => 'settlement',
            ], 200),
            "https://api.sandbox.midtrans.com/v2/{$pay4->midtrans_order_id}/status" => Http::response([
                'status_code' => '404',
                'status_message' => "Transaction doesn't exist.",
            ], 404),
            "https://api.sandbox.midtrans.com/v2/{$pay5->midtrans_order_id}/status" => Http::response([
                'status_code' => '407',
                'order_id' => $pay5->midtrans_order_id,
                'gross_amount' => number_format($order5->total_amount, 2, '.', ''),
                'payment_type' => 'bank_transfer',
                'transaction_status' => 'expire',
            ], 200),
        ]);

        // Assert Kasus 1
        $this->actingAs($this->siti)
            ->postJson(route('orders.sync-payment', $order1))
            ->assertOk()
            ->assertJson(['paid' => true, 'order_status' => Order::STATUS_PAID]);
        $order1->refresh();
        $pay1->refresh();
        $this->assertEquals(Order::STATUS_PAID, $order1->status);
        $this->assertEquals('2026-12-20 16:45:00', $order1->paid_at->format('Y-m-d H:i:s'));
        $this->assertEquals('qris', $pay1->payment_type);
        $this->assertEquals(1, $order1->histories()->where('to_status', Order::STATUS_PAID)->count());

        // Assert Kasus 2
        $this->actingAs($this->siti)
            ->postJson(route('orders.sync-payment', $order2))
            ->assertOk()
            ->assertJson(['paid' => true, 'order_status' => Order::STATUS_PAID]);
        $this->assertEquals(Order::STATUS_PAID, $order2->fresh()->status);

        // Assert Kasus 3 (mismatch nominal ditolak 422)
        $this->actingAs($this->siti)
            ->postJson(route('orders.sync-payment', $order3))
            ->assertStatus(422);
        $this->assertEquals(Order::STATUS_WAITING_PAYMENT, $order3->fresh()->status);

        // Assert Kasus 4 (Midtrans 404 ditangani ramah)
        $this->actingAs($this->siti)
            ->postJson(route('orders.sync-payment', $order4))
            ->assertOk()
            ->assertJson(['paid' => false, 'transaction_status' => 'pending']);

        // Assert Kasus 5 (Expire setelah deadline melepas kuota 3 pcs tepat 1x)
        $this->actingAs($this->siti)
            ->postJson(route('orders.sync-payment', $order5))
            ->assertOk()
            ->assertJson(['paid' => false, 'order_status' => Order::STATUS_EXPIRED]);
        $this->assertEquals(Order::STATUS_EXPIRED, $order5->fresh()->status);
        $this->assertEquals($allocBeforeExpire - 3, $order5->batch->fresh()->allocated_units);
    }
}
