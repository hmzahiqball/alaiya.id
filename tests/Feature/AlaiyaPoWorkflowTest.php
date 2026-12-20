<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PoBatch;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlaiyaPoWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_guest_can_view_catalog_and_product_detail(): void
    {
        $this->get(route('home'))->assertOk()->assertSee('alaiya.id');
        $this->get(route('catalog.index'))->assertOk()->assertSee('Alaiya Daily Voal Scarf');

        $product = Product::where('slug', 'alaiya-daily-voal-scarf')->firstOrFail();
        $this->get(route('catalog.show', $product))->assertOk()->assertSee('115 cm');
    }

    public function test_guest_and_customer_cannot_access_admin_routes(): void
    {
        $this->get(route('admin.products.index'))->assertRedirect(route('login'));

        $customer = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
        $this->actingAs($customer)->get(route('admin.products.index'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.reports.export-sales'))->assertForbidden();
    }

    public function test_customer_can_checkout_po_and_reserve_quota(): void
    {
        $customer = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
        $product = Product::with(['activeVariants', 'openBatch'])->where('slug', 'alaiya-daily-voal-scarf')->firstOrFail();
        $initialAllocated = $product->openBatch->allocated_units;

        $this->actingAs($customer)->post(route('checkout.add'), [
            'product_id' => $product->id,
            'variant_id' => $product->activeVariants->first()->id,
            'quantity' => 3,
        ])->assertRedirect(route('checkout.index'));

        $this->actingAs($customer)->post(route('checkout.store'), [
            'recipient_name' => 'Siti Aisyah',
            'recipient_phone' => '081234567890',
            'shipping_address' => 'Jl. Gegerkalong No. 45',
            'postal_code' => '40153',
            'courier' => 'JNE Reguler',
        ])->assertRedirect();

        $this->assertEquals($initialAllocated + 3, $product->openBatch->fresh()->allocated_units);
    }

    public function test_admin_cannot_lower_quota_below_allocated_units(): void
    {
        $admin = User::where('email', 'admin@alaiya.id')->firstOrFail();
        $batch = PoBatch::where('batch_code', 'PO-12-VOAL')->firstOrFail();

        $this->actingAs($admin)->patch(route('admin.batches.update', $batch), [
            'quota_total' => 10,
            'status' => 'open',
        ])->assertSessionHas('error');

        $this->assertEquals(100, $batch->fresh()->quota_total);
    }

    public function test_customer_cannot_view_other_customers_order(): void
    {
        $siti = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
        $rinaOrder = Order::where('order_number', 'PO-2026-002')->firstOrFail();

        $this->actingAs($siti)->get(route('orders.show', $rinaOrder))->assertForbidden();
    }

    public function test_live_chat_persists_messages_between_customer_and_admin(): void
    {
        $siti = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();

        $this->actingAs($siti)->post(route('chat.send'), [
            'body' => 'Apakah warna Navy masih tersedia?',
        ])->assertRedirect();

        $this->actingAs($siti)->get(route('chat.index'))
            ->assertOk()
            ->assertSee('Apakah warna Navy masih tersedia?');
    }

    public function test_ac03_and_ac04_auth_register_profile_logout_and_role_redirect(): void
    {
        // AC-04: Guest membuka checkout diarahkan ke halaman login (/masuk)
        $this->get(route('checkout.index'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('Masuk atau Daftar Akun');
        $this->get(route('register'))->assertOk()->assertSee('Daftar Baru');

        // AC-03 & BR-01: Daftar baru selalu menghasilkan role customer (meski mengirim role=admin)
        $this->post(route('register.post'), [
            'name' => 'Budi Santoso',
            'email' => 'budi@mahasiswa.ac.id',
            'phone' => '081299998888',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'role' => 'admin',
        ])->assertRedirect(route('catalog.index'));

        $budi = User::where('email', 'budi@mahasiswa.ac.id')->firstOrFail();
        $this->assertEquals('customer', $budi->role);
        $this->assertAuthenticatedAs($budi);

        // AC-03: Mengubah profil tersimpan di database
        $this->put(route('profile.update'), [
            'name' => 'Budi Santoso Update',
            'phone' => '081277776666',
            'address' => 'Jl. Ciwaruga No. 10, Bandung',
            'postal_code' => '40559',
        ])->assertRedirect();

        $this->assertEquals('Budi Santoso Update', $budi->fresh()->name);
        $this->assertEquals('40559', $budi->fresh()->postal_code);

        // AC-03: Logout mengakhiri sesi
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();

        // Login ulang sebagai Pelanggan & Login sebagai Admin otomatis ke Panel Admin
        $this->post(route('login.post'), [
            'email' => 'budi@mahasiswa.ac.id',
            'password' => 'rahasia123',
        ])->assertRedirect(route('orders.index'));
        $this->post(route('logout'));

        $this->post(route('login.post'), [
            'email' => 'admin@alaiya.id',
            'password' => 'password',
        ])->assertRedirect(route('admin.products.index'));
    }
}
