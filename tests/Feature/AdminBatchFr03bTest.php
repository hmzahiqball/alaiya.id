<?php

namespace Tests\Feature;

use App\Models\PoBatch;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminBatchFr03bTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_ac05_admin_can_open_new_batch_with_100_quota_and_accept_orders(): void
    {
        $admin = User::where('email', 'admin@alaiya.id')->firstOrFail();
        $customer = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
        // Produk Inner Ciput dari seeder batch lamanya (PO-11-CIPUT) sudah closed
        $ciput = Product::with('activeVariants')->where('slug', 'alaiya-inner-ciput-nyaman')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.batches.store'), [
            'product_id' => $ciput->id,
            'batch_code' => 'PO-13-CIPUT',
            'title' => 'Batch PO #13 — Inner Ciput',
            'start_at' => now()->subHour()->format('Y-m-d H:i:s'),
            'end_at' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'quota_total' => 100,
            'production_estimate' => '5-7 hari kerja',
            'status' => 'open',
        ])->assertRedirect(route('admin.products.index'));

        $batch = PoBatch::where('batch_code', 'PO-13-CIPUT')->firstOrFail();
        $this->assertEquals('open', $batch->status);
        $this->assertEquals(100, $batch->quota_total);

        session()->forget('success');
        $this->get(route('catalog.show', $ciput))
            ->assertOk()
            ->assertSee('PO Dibuka')
            ->assertSee('Sisa Kuota: 100 / 100 pcs');

        $this->actingAs($customer)->post(route('checkout.add'), [
            'product_id' => $ciput->id,
            'variant_id' => $ciput->activeVariants->first()->id,
            'quantity' => 2,
        ])->assertRedirect(route('checkout.index'));
    }

    public function test_ac06_br02_admin_cannot_open_second_active_batch_for_same_product(): void
    {
        $admin = User::where('email', 'admin@alaiya.id')->firstOrFail();
        $voal = Product::where('slug', 'alaiya-daily-voal-scarf')->firstOrFail();

        // 1. Coba buka batch baru berstatus open saat PO-12-VOAL masih open -> ditolak
        $this->actingAs($admin)->post(route('admin.batches.store'), [
            'product_id' => $voal->id,
            'batch_code' => 'PO-13-VOAL-DUP',
            'title' => 'Batch PO #13 Duplikat',
            'start_at' => now()->format('Y-m-d H:i:s'),
            'end_at' => now()->addDays(7)->format('Y-m-d H:i:s'),
            'quota_total' => 100,
            'production_estimate' => '7-10 hari kerja',
            'status' => 'open',
        ])->assertSessionHas('error');

        $this->assertDatabaseMissing('po_batches', ['batch_code' => 'PO-13-VOAL-DUP']);

        // 2. Buat batch terjadwal (scheduled) diperbolehkan, tapi diubah ke open saat batch lama masih aktif -> ditolak
        $this->actingAs($admin)->post(route('admin.batches.store'), [
            'product_id' => $voal->id,
            'batch_code' => 'PO-13-VOAL-NEXT',
            'title' => 'Batch PO #13 Mendatang',
            'start_at' => now()->addDays(15)->format('Y-m-d H:i:s'),
            'end_at' => now()->addDays(25)->format('Y-m-d H:i:s'),
            'quota_total' => 100,
            'production_estimate' => '7-10 hari kerja',
            'status' => 'scheduled',
        ])->assertRedirect(route('admin.products.index'));

        $scheduledBatch = PoBatch::where('batch_code', 'PO-13-VOAL-NEXT')->firstOrFail();

        $this->actingAs($admin)->patch(route('admin.batches.update', $scheduledBatch), [
            'quota_total' => 100,
            'status' => 'open',
        ])->assertSessionHas('error');

        $this->assertEquals('scheduled', $scheduledBatch->fresh()->status);
    }

    public function test_ac06_br03_admin_cannot_lower_quota_to_80_when_81_allocated_but_can_edit_valid_details(): void
    {
        $admin = User::where('email', 'admin@alaiya.id')->firstOrFail();
        $batch = PoBatch::where('batch_code', 'PO-12-VOAL')->firstOrFail();
        $batch->update(['allocated_units' => 81, 'quota_total' => 100]);

        // Skenario AC-06 persis: turunkan kuota jadi 80 saat 81 teralokasi -> ditolak
        $this->actingAs($admin)->patch(route('admin.batches.update', $batch), [
            'quota_total' => 80,
            'status' => 'open',
        ])->assertSessionHas('error');

        $this->assertEquals(100, $batch->fresh()->quota_total);
        $this->assertEquals(81, $batch->fresh()->allocated_units);

        // Edit valid (kuota 90 >= 81 + ubah judul & estimasi) -> diterima
        $this->actingAs($admin)->patch(route('admin.batches.update', $batch), [
            'title' => 'Batch PO #12 — Daily Voal (Diperpanjang)',
            'start_at' => now()->subDays(3)->format('Y-m-d H:i:s'),
            'end_at' => now()->addDays(14)->format('Y-m-d H:i:s'),
            'quota_total' => 90,
            'production_estimate' => '8-10 hari kerja',
            'status' => 'open',
        ])->assertRedirect(route('admin.products.index'));

        $this->assertEquals(90, $batch->fresh()->quota_total);
        $this->assertEquals(9, $batch->fresh()->remainingQuota());
        $this->assertEquals('8-10 hari kerja', $batch->fresh()->production_estimate);
    }

    public function test_ac33_scheduled_and_closed_batch_block_customer_orders(): void
    {
        $admin = User::where('email', 'admin@alaiya.id')->firstOrFail();
        $customer = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();

        // 1. Tutup batch PO-12-VOAL lewat tombol Tutup Batch PO
        $voal = Product::with('activeVariants')->where('slug', 'alaiya-daily-voal-scarf')->firstOrFail();
        $voalBatch = PoBatch::where('batch_code', 'PO-12-VOAL')->firstOrFail();

        $this->actingAs($admin)->patch(route('admin.batches.close', $voalBatch))
            ->assertRedirect(route('admin.products.index'));

        $this->assertEquals('closed', $voalBatch->fresh()->status);

        $this->actingAs($customer)->post(route('checkout.add'), [
            'product_id' => $voal->id,
            'variant_id' => $voal->activeVariants->first()->id,
            'quantity' => 1,
        ])->assertSessionHas('error');

        // 2. Jadwalkan batch masa depan pada produk Voal yang batch lamanya sudah ditutup (AC-33)
        $this->actingAs($admin)->post(route('admin.batches.store'), [
            'product_id' => $voal->id,
            'batch_code' => 'PO-14-VOAL-FUTURE',
            'title' => 'Batch PO #14 Mendatang',
            'start_at' => now()->addDays(3)->format('Y-m-d H:i:s'),
            'end_at' => now()->addDays(12)->format('Y-m-d H:i:s'),
            'quota_total' => 100,
            'production_estimate' => '7 hari kerja',
            'status' => 'open',
        ])->assertRedirect(route('admin.products.index'));

        // Walau status open tapi start_at masih 3 hari lagi -> ditolak saat checkout (AC-33)
        $this->actingAs($customer)->post(route('checkout.add'), [
            'product_id' => $voal->id,
            'variant_id' => $voal->activeVariants->first()->id,
            'quantity' => 1,
        ])->assertSessionHas('error');
    }
}