<?php

namespace Tests\Feature;

use App\Models\PoBatch;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogFr01Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_ac01_guest_sees_product_detail_with_live_quota_and_active_variants_only(): void
    {
        $product = Product::where('slug', 'alaiya-daily-voal-scarf')->firstOrFail();
        ProductVariant::where('product_id', $product->id)->where('color_name', 'Navy')->update(['is_active' => false]);

        $this->get(route('catalog.show', $product))
            ->assertOk()
            ->assertSee('Voal Ultrafine Premium')
            ->assertSee('115 cm')
            ->assertSee('Sage Green')
            ->assertDontSee('Navy')
            ->assertSee('Sisa Kuota: 65 / 100 pcs')
            ->assertSee('PO Dibuka')
            ->assertSee('Masuk untuk Pesan PO');
    }

    public function test_ac02_inactive_product_is_hidden_and_returns_404(): void
    {
        $product = Product::where('slug', 'alaiya-blouse-linen-rutin')->firstOrFail();
        $product->update(['is_active' => false]);

        $this->get(route('catalog.index'))->assertOk()->assertDontSee('Alaiya Blouse Linen Rutin');
        $this->get(route('catalog.show', $product))->assertNotFound();
    }

    public function test_ac02_closed_batch_stays_visible_but_cannot_be_ordered(): void
    {
        $product = Product::where('slug', 'alaiya-inner-ciput-nyaman')->firstOrFail();

        $this->get(route('catalog.index'))->assertSee('Alaiya Inner Ciput Nyaman');
        $this->get(route('catalog.show', $product))
            ->assertOk()
            ->assertSee('Batch Ditutup')
            ->assertDontSee('Tambah ke Keranjang')
            ->assertDontSee('Masuk untuk Pesan PO');
    }

    public function test_ac02_scheduled_batch_shows_coming_soon_with_start_date(): void
    {
        $product = Product::create([
            'name' => 'Alaiya Bergo Instan',
            'slug' => 'alaiya-bergo-instan',
            'category' => 'Scarf Harian',
            'price' => 45000,
            'material' => 'Jersey Premium',
            'dimensions' => 'All Size',
            'is_active' => true,
        ]);
        $batch = PoBatch::create([
            'product_id' => $product->id,
            'batch_code' => 'PO-13-BERGO',
            'title' => 'Batch PO #13 — Bergo',
            'start_at' => now()->addDays(3),
            'end_at' => now()->addDays(10),
            'quota_total' => 100,
            'status' => 'scheduled',
        ]);

        $this->get(route('catalog.show', $product))
            ->assertOk()
            ->assertSee('Segera Dibuka')
            ->assertSee($batch->start_at->format('d M Y'))
            ->assertDontSee('Masuk untuk Pesan PO');
    }

    public function test_ac31_search_and_category_filter_show_only_matching_active_products(): void
    {
        Product::create([
            'name' => 'Voal Scarf Lama',
            'slug' => 'voal-scarf-lama',
            'category' => 'Scarf Harian',
            'price' => 40000,
            'material' => 'Voal',
            'dimensions' => '115 cm',
            'is_active' => false,
        ]);

        $this->get(route('catalog.index', ['search' => 'voal', 'category' => 'Scarf Harian']))
            ->assertOk()
            ->assertSee('Alaiya Daily Voal Scarf')
            ->assertDontSee('Alaiya Pashmina Ceruty Daily')
            ->assertDontSee('Voal Scarf Lama');

        $this->get(route('catalog.index', ['search' => 'tidakada123']))
            ->assertOk()
            ->assertSee('Produk tidak ditemukan');
    }
}