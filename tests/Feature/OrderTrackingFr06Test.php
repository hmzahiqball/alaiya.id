<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderTrackingFr06Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_ac13_customer_views_5_step_tracking_and_confirms_shipped_order_received(): void
    {
        $siti = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
        $admin = User::where('email', 'admin@alaiya.id')->firstOrFail();
        $order = Order::where('order_number', 'PO-2026-001')->firstOrFail();

        $order->update([
            'status' => Order::STATUS_SHIPPED,
            'courier' => 'JNE Reguler',
            'tracking_number' => 'JNE-ALAIYA-998877',
        ]);

        OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => Order::STATUS_IN_PRODUCTION,
            'to_status' => Order::STATUS_SHIPPED,
            'changed_by' => $admin->id,
            'note' => 'Dikirim via JNE Reguler (Resi: JNE-ALAIYA-998877).',
            'created_at' => now()->subMinutes(15),
        ]);

        // 1. Detail pesanan menampilkan 5 tahap Midtrans, resi, kurir, riwayat WIB + pelaku, dan tombol Pesanan Diterima
        $this->actingAs($siti)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('1. Menunggu Pembayaran')
            ->assertSee('2. Dibayar')
            ->assertSee('3. Diproduksi')
            ->assertSee('4. Dikirim')
            ->assertSee('5. Selesai')
            ->assertDontSee('2. Menunggu Verifikasi')
            ->assertSee('JNE Reguler')
            ->assertSee('JNE-ALAIYA-998877')
            ->assertSee('WIB')
            ->assertSee($admin->name . ' (Admin)')
            ->assertSee($siti->name . ' (Pelanggan)')
            ->assertSee('Pesanan Diterima');

        $historyCountBefore = $order->histories()->count();

        // 2. Pelanggan pemilik menekan tombol Pesanan Diterima
        $this->actingAs($siti)
            ->post(route('orders.receive', $order))
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertSame($historyCountBefore + 1, $order->histories()->count());

        $latestHistory = $order->histories()->reorder('id', 'desc')->firstOrFail();
        $this->assertSame(Order::STATUS_SHIPPED, $latestHistory->from_status);
        $this->assertSame(Order::STATUS_COMPLETED, $latestHistory->to_status);
        $this->assertSame($siti->id, $latestHistory->changed_by);

        // 3. Setelah selesai, tombol Pesanan Diterima tidak tampil lagi
        $this->actingAs($siti)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Selesai')
            ->assertDontSee('Pesanan Diterima');
    }

    public function test_ac13_waiting_payment_shows_midtrans_placeholder_and_terminated_shows_reason_and_system_actor(): void
    {
        $siti = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
        $order = Order::where('order_number', 'PO-2026-001')->firstOrFail();

        // Status menunggu_pembayaran menampilkan ringkasan tagihan + tenggat WIB + placeholder Midtrans (tanpa form bukti manual)
        $order->update(['status' => Order::STATUS_WAITING_PAYMENT]);

        $this->actingAs($siti)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Pembayaran via Midtrans Demo (Sandbox)')
            ->assertSee('Cek Status Pembayaran')
            ->assertSee('WIB')
            ->assertDontSee('Pembayaran Manual & Unggah Bukti', false)
            ->assertDontSee('Pesanan Diterima');

        // Status kedaluwarsa menampilkan alasan pembatalan dan pelaku Sistem pada riwayat
        $order->update([
            'status' => Order::STATUS_EXPIRED,
            'cancellation_reason' => 'Melewati batas pembayaran 24 jam.',
        ]);

        OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => Order::STATUS_WAITING_PAYMENT,
            'to_status' => Order::STATUS_EXPIRED,
            'changed_by' => null,
            'note' => 'Pesanan kedaluwarsa otomatis oleh sistem.',
            'created_at' => now(),
        ]);

        $this->actingAs($siti)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Melewati batas pembayaran 24 jam.')
            ->assertSee('Pelaku: Sistem')
            ->assertDontSee('Pesanan Diterima');
    }

    public function test_ac14_guest_is_redirected_to_login_and_customer_cannot_access_or_confirm_other_customers_order(): void
    {
        $siti = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
        $rinaOrder = Order::where('order_number', 'PO-2026-002')->firstOrFail();

        $rinaOrder->update([
            'status' => Order::STATUS_SHIPPED,
            'tracking_number' => 'JNT-RINA-12345',
        ]);

        // Guest diarahkan ke /masuk
        $this->get(route('orders.index'))->assertRedirect(route('login'));
        $this->get(route('orders.show', $rinaOrder))->assertRedirect(route('login'));
        $this->post(route('orders.receive', $rinaOrder))->assertRedirect(route('login'));

        $historyCountBefore = $rinaOrder->histories()->count();

        // Pelanggan A (Siti) mencoba GET detail & POST Pesanan Diterima milik Pelanggan B (Rina) -> 403 Forbidden
        $this->actingAs($siti)
            ->get(route('orders.show', $rinaOrder))
            ->assertForbidden()
            ->assertDontSee('JNT-RINA-12345');

        $this->actingAs($siti)
            ->post(route('orders.receive', $rinaOrder))
            ->assertForbidden();

        // Status dan riwayat pesanan B tidak berubah
        $this->assertSame(Order::STATUS_SHIPPED, $rinaOrder->fresh()->status);
        $this->assertSame($historyCountBefore, $rinaOrder->histories()->count());
    }

    public function test_ac24_owner_cannot_confirm_receipt_when_order_status_is_not_shipped(): void
    {
        $siti = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
        $order = Order::where('order_number', 'PO-2026-001')->firstOrFail();

        $invalidStatuses = [
            Order::STATUS_WAITING_PAYMENT,
            Order::STATUS_PAID,
            Order::STATUS_IN_PRODUCTION,
            Order::STATUS_COMPLETED,
            Order::STATUS_CANCELLED,
            Order::STATUS_EXPIRED,
        ];

        foreach ($invalidStatuses as $status) {
            $order->update(['status' => $status]);
            $historyCountBefore = $order->histories()->count();

            // Tombol tidak muncul di halaman detail
            $this->actingAs($siti)
                ->get(route('orders.show', $order))
                ->assertOk()
                ->assertDontSee('Pesanan Diterima');

            // POST langsung ditolak dengan pesan error, status dan riwayat tetap
            $this->actingAs($siti)
                ->from(route('orders.show', $order))
                ->post(route('orders.receive', $order))
                ->assertRedirect(route('orders.show', $order))
                ->assertSessionHasErrors('status');

            $this->assertSame($status, $order->fresh()->status);
            $this->assertSame($historyCountBefore, $order->histories()->count());
        }
    }
}