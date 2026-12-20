<?php

namespace Database\Seeders;

use App\Models\PoBatch;
use App\Models\Product;
use Illuminate\Database\Seeder;

class PoBatchSeeder extends Seeder
{
    public function run(): void
    {
        $batches = [
            [
                'product_slug' => 'alaiya-daily-voal-scarf',
                'batch_code' => 'PO-12-VOAL',
                'title' => 'Batch PO #12 — Daily Voal',
                'start_at' => now()->subDays(3),
                'end_at' => now()->addDays(11),
                'quota_total' => 100,
                'allocated_units' => 35,
                'status' => 'open',
                'production_estimate' => '7-10 hari kerja setelah batch tutup',
            ],
            [
                'product_slug' => 'alaiya-pashmina-ceruty-daily',
                'batch_code' => 'PO-12-PASH',
                'title' => 'Batch PO #12 — Pashmina Ceruty',
                'start_at' => now()->subDays(3),
                'end_at' => now()->addDays(11),
                'quota_total' => 100,
                'allocated_units' => 58,
                'status' => 'open',
                'production_estimate' => '7-10 hari kerja setelah batch tutup',
            ],
            [
                'product_slug' => 'alaiya-blouse-linen-rutin',
                'batch_code' => 'PO-12-BLOUSE',
                'title' => 'Batch PO #12 — Blouse Linen',
                'start_at' => now()->subDays(3),
                'end_at' => now()->addDays(11),
                'quota_total' => 100,
                'allocated_units' => 82,
                'status' => 'open',
                'production_estimate' => '10-14 hari kerja setelah batch tutup',
            ],
            [
                'product_slug' => 'alaiya-inner-ciput-nyaman',
                'batch_code' => 'PO-11-CIPUT',
                'title' => 'Batch PO #11 — Inner Ciput (Tutup)',
                'start_at' => now()->subDays(20),
                'end_at' => now()->subDays(5),
                'quota_total' => 100,
                'allocated_units' => 100,
                'status' => 'closed',
                'production_estimate' => 'Sedang dalam tahap distribusi',
            ],
        ];

        foreach ($batches as $data) {
            $product = Product::where('slug', $data['product_slug'])->firstOrFail();
            unset($data['product_slug']);

            PoBatch::updateOrCreate(
                ['batch_code' => $data['batch_code']],
                array_merge($data, ['product_id' => $product->id])
            );
        }
    }
}