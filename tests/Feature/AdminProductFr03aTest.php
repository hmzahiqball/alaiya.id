<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminProductFr03aTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_ac05_admin_can_create_published_product_with_photo_upload_and_variants(): void
    {
        Storage::fake('public');
        $admin = User::where('email', 'admin@alaiya.id')->firstOrFail();

        // 1x1 PNG valid agar tidak bergantung pada ekstensi GD di Windows
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $photo = UploadedFile::fake()->createWithContent('scarf-baru.png', $pngBytes);

        $this->actingAs($admin)->post(route('admin.products.store'), [
            'name' => 'Alaiya Square Cotton Voile',
            'category' => 'Scarf Harian',
            'price' => 52000,
            'material' => 'Cotton Voile Breathable',
            'dimensions' => '115 cm × 115 cm',
            'description' => 'Scarf katun harian adem.',
            'colors' => 'Sage Green, Navy',
            'image_file' => $photo,
            'publish_action' => 'publish',
        ])->assertRedirect(route('admin.products.index'));

        $product = Product::where('name', 'Alaiya Square Cotton Voile')->firstOrFail();
        $this->assertTrue($product->is_active);
        $this->assertStringStartsWith('/storage/products/', $product->image_url);
        $this->assertCount(2, $product->variants);

        $this->get(route('catalog.index'))->assertOk()->assertSee('Alaiya Square Cotton Voile');
    }

    public function test_ac02_admin_can_save_draft_edit_product_and_toggle_visibility(): void
    {
        $admin = User::where('email', 'admin@alaiya.id')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.products.store'), [
            'name' => 'Alaiya Tunik Polos',
            'category' => 'Blouse & Tunik',
            'price' => 95000,
            'material' => 'Rayon Twill',
            'dimensions' => 'LD 108 cm, Panjang 75 cm',
            'colors' => 'Cream Oat',
            'publish_action' => 'draft',
        ])->assertRedirect(route('admin.products.index'));

        $product = Product::where('name', 'Alaiya Tunik Polos')->firstOrFail();
        $this->assertFalse($product->is_active);
        session()->forget('success');
        $this->get(route('catalog.index'))->assertDontSee('Alaiya Tunik Polos');

        // Edit produk & terbitkan
        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            'name' => 'Alaiya Tunik Polos Harian',
            'category' => 'Blouse & Tunik',
            'price' => 99000,
            'material' => 'Rayon Twill Premium',
            'dimensions' => 'LD 110 cm, Panjang 75 cm',
            'image_url' => 'https://images.unsplash.com/photo-1594633312681-425c7b97ccd1?auto=format&fit=crop&w=900&q=80',
            'publish_action' => 'publish',
        ])->assertRedirect(route('admin.products.index'));

        $this->assertTrue($product->fresh()->is_active);
        $this->assertEquals(99000, $product->fresh()->price);
        $this->get(route('catalog.show', $product->fresh()))->assertOk()->assertSee('99.000');

        // Toggle nonaktif kembali (AC-02)
        $this->actingAs($admin)->patch(route('admin.products.toggle', $product))->assertRedirect();
        $this->get(route('catalog.show', $product->fresh()))->assertNotFound();
    }

    public function test_non_batik_rule_rejects_batik_product_or_category(): void
    {
        $admin = User::where('email', 'admin@alaiya.id')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.products.store'), [
            'name' => 'Kemeja Batik Pekalongan',
            'category' => 'Batik Formal',
            'price' => 120000,
            'material' => 'Katun',
            'dimensions' => 'All Size',
            'colors' => 'Coklat',
        ])->assertSessionHasErrors(['name', 'category']);
    }

    public function test_ac32_admin_can_add_edit_and_disable_variant_blocking_customer_order(): void
    {
        $admin = User::where('email', 'admin@alaiya.id')->firstOrFail();
        $customer = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
        $product = Product::where('slug', 'alaiya-daily-voal-scarf')->firstOrFail();

        // Tambah varian baru
        $this->actingAs($admin)->post(route('admin.variants.store', $product), [
            'color_name' => 'Lilac',
            'color_hex' => '#BFA2DB',
        ])->assertRedirect();

        $variant = ProductVariant::where('product_id', $product->id)->where('color_name', 'Lilac')->firstOrFail();

        // Edit nama & kode warna hex varian
        $this->actingAs($admin)->put(route('admin.variants.update', $variant), [
            'color_name' => 'Soft Lilac',
            'color_hex' => '#C8B6E2',
        ])->assertRedirect();

        $this->assertEquals('Soft Lilac', $variant->fresh()->color_name);

        // Nonaktifkan varian (AC-32)
        $this->actingAs($admin)->patch(route('admin.variants.toggle', $variant))->assertRedirect();
        $this->assertFalse($variant->fresh()->is_active);

        // Varian hilang dari detail produk publik & ditolak saat pelanggan mencoba pesan
        session()->forget('success');
        $this->get(route('catalog.show', $product))->assertOk()->assertDontSee('Soft Lilac');

        $this->actingAs($customer)->post(route('checkout.add'), [
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
        ])->assertSessionHas('error');
    }
}