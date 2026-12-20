<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = [
            [
                'product' => [
                    'slug' => 'alaiya-daily-voal-scarf',
                    'name' => 'Alaiya Daily Voal Scarf',
                    'category' => 'Scarf Harian',
                    'price' => 49000,
                    'material' => 'Voal Ultrafine Premium',
                    'dimensions' => '115 cm × 115 cm (All Size / Standar Harian)',
                    'description' => 'Scarf harian berbahan Voal Ultrafine yang ringan, tidak menerawang, dan mudah dibentuk untuk aktivitas kuliah maupun kerja seharian. Desain polos modern tanpa unsur batik.',
                    'image_url' => 'https://images.unsplash.com/photo-1584917865442-de89df76afd3?auto=format&fit=crop&w=900&q=80',
                    'is_active' => true,
                ],
                'variants' => [
                    ['Sage Green', '#6F8F7E'],
                    ['Dusty Rose', '#C48B8E'],
                    ['Cream Oat', '#E0D5C4'],
                    ['Charcoal', '#36393F'],
                    ['Navy', '#253659'],
                ],
            ],
            [
                'product' => [
                    'slug' => 'alaiya-pashmina-ceruty-daily',
                    'name' => 'Alaiya Pashmina Ceruty Daily',
                    'category' => 'Scarf Harian',
                    'price' => 55000,
                    'material' => 'Ceruty Babydoll Armany',
                    'dimensions' => '180 cm × 75 cm (Jatuh & Mudah Diatur)',
                    'description' => 'Pashmina harian berbahan Ceruty Babydoll yang flowy, ringan, dan nyaman dipakai dari pagi hingga sore. Polos minimalis tanpa motif batik.',
                    'image_url' => 'https://images.unsplash.com/photo-1601924994987-69e26d50dc26?auto=format&fit=crop&w=900&q=80',
                    'is_active' => true,
                ],
                'variants' => [
                    ['Warm Oat', '#D9CBB8'],
                    ['Mocha', '#8C6D5A'],
                    ['Black', '#18181B'],
                    ['Soft Olive', '#7A8463'],
                ],
            ],
            [
                'product' => [
                    'slug' => 'alaiya-blouse-linen-rutin',
                    'name' => 'Alaiya Blouse Linen Rutin',
                    'category' => 'Daily Wear',
                    'price' => 89000,
                    'material' => 'Cotton Linen Blend Breathable',
                    'dimensions' => 'All Size Fit S–XL (LD 104 cm, Panjang 65 cm, Lengan 56 cm)',
                    'description' => 'Atasan harian berbahan linen blend yang rapi untuk ke kantor maupun kampus. Potongan relaxed fit yang nyaman tanpa unsur batik.',
                    'image_url' => 'https://images.unsplash.com/photo-1594633312681-425c7b97ccd1?auto=format&fit=crop&w=900&q=80',
                    'is_active' => true,
                ],
                'variants' => [
                    ['Broken White', '#F3F1EC'],
                    ['Dusty Pink', '#C9969B'],
                    ['Sage', '#6F8F7E'],
                ],
            ],
            [
                'product' => [
                    'slug' => 'alaiya-inner-ciput-nyaman',
                    'name' => 'Alaiya Inner Ciput Nyaman',
                    'category' => 'Aksesoris Hijab',
                    'price' => 25000,
                    'material' => 'Kaos Rayon Spandex Premium',
                    'dimensions' => 'All Size (Elastic Fit, Anti Pusing)',
                    'description' => 'Inner ciput harian berbahan rayon spandex yang adem dan tidak menekan telinga. Batch PO #11 telah ditutup dan kuota terpenuhi.',
                    'image_url' => 'https://images.unsplash.com/photo-1523381210434-271e8be1f52b?auto=format&fit=crop&w=900&q=80',
                    'is_active' => true,
                ],
                'variants' => [
                    ['Nude', '#D6BFA9'],
                    ['Charcoal', '#36393F'],
                    ['Black', '#18181B'],
                ],
            ],
        ];

        foreach ($catalog as $entry) {
            $product = Product::updateOrCreate(
                ['slug' => $entry['product']['slug']],
                $entry['product']
            );

            foreach ($entry['variants'] as [$colorName, $colorHex]) {
                ProductVariant::updateOrCreate(
                    ['product_id' => $product->id, 'color_name' => $colorName],
                    ['color_hex' => $colorHex, 'is_active' => true]
                );
            }
        }
    }
}