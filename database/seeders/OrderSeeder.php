<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PoBatch;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;

class OrderSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('email', 'admin@alaiya.id')->firstOrFail();
        $siti = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
        $rina = User::where('email', 'rina@pegawai.id')->firstOrFail();

        // Sample Order 1: Menunggu Verifikasi (Siti)
        if (!Order::where('order_number', 'PO-2026-001')->exists()) {
            $p1 = Product::with('variants')->where('slug', 'alaiya-daily-voal-scarf')->firstOrFail();
            $v1 = $p1->variants->firstWhere('color_name', 'Sage Green') ?? $p1->variants->first();
            $b1 = PoBatch::where('batch_code', 'PO-12-VOAL')->firstOrFail();

            $o1 = Order::create([
                'order_number' => 'PO-2026-001',
                'user_id' => $siti->id,
                'po_batch_id' => $b1->id,
                'recipient_name' => $siti->name,
                'recipient_phone' => $siti->phone,
                'shipping_address' => $siti->address,
                'postal_code' => $siti->postal_code,
                'courier' => 'JNE Reguler',
                'shipping_cost' => 12000,
                'subtotal' => 98000,
                'total_amount' => 110000,
                'payment_deadline' => now()->addHours(20),
                'status' => Order::STATUS_WAITING_VERIFICATION,
            ]);

            OrderItem::create([
                'order_id' => $o1->id,
                'product_variant_id' => $v1->id,
                'product_name_snapshot' => $p1->name,
                'variant_name_snapshot' => $v1->color_name,
                'unit_price' => 49000,
                'quantity' => 2,
                'line_total' => 98000,
            ]);

            Payment::create([
                'order_id' => $o1->id,
                'proof_path' => 'sample-proof-po-001.jpg',
                'amount' => 110000,
                'status' => 'pending',
            ]);

            OrderStatusHistory::create([
                'order_id' => $o1->id,
                'from_status' => null,
                'to_status' => Order::STATUS_WAITING_PAYMENT,
                'changed_by' => $siti->id,
                'note' => 'Pesanan dibuat, kuota 2 pcs dicadangkan.',
                'created_at' => now()->subHours(2),
            ]);

            OrderStatusHistory::create([
                'order_id' => $o1->id,
                'from_status' => Order::STATUS_WAITING_PAYMENT,
                'to_status' => Order::STATUS_WAITING_VERIFICATION,
                'changed_by' => $siti->id,
                'note' => 'Pelanggan mengunggah bukti transfer BCA Rp 110.000.',
                'created_at' => now()->subHour(),
            ]);
        }

        // Sample Order 2: Dibayar (Rina)
        if (!Order::where('order_number', 'PO-2026-002')->exists()) {
            $p2 = Product::with('variants')->where('slug', 'alaiya-pashmina-ceruty-daily')->firstOrFail();
            $v2 = $p2->variants->firstWhere('color_name', 'Warm Oat') ?? $p2->variants->first();
            $b2 = PoBatch::where('batch_code', 'PO-12-PASH')->firstOrFail();

            $o2 = Order::create([
                'order_number' => 'PO-2026-002',
                'user_id' => $rina->id,
                'po_batch_id' => $b2->id,
                'recipient_name' => $rina->name,
                'recipient_phone' => $rina->phone,
                'shipping_address' => $rina->address,
                'postal_code' => $rina->postal_code,
                'courier' => 'J&T Express',
                'shipping_cost' => 12000,
                'subtotal' => 110000,
                'total_amount' => 122000,
                'payment_deadline' => now()->subHours(5),
                'status' => Order::STATUS_PAID,
            ]);

            OrderItem::create([
                'order_id' => $o2->id,
                'product_variant_id' => $v2->id,
                'product_name_snapshot' => $p2->name,
                'variant_name_snapshot' => $v2->color_name,
                'unit_price' => 55000,
                'quantity' => 2,
                'line_total' => 110000,
            ]);

            Payment::create([
                'order_id' => $o2->id,
                'proof_path' => 'sample-proof-po-002.jpg',
                'amount' => 122000,
                'status' => 'approved',
                'verified_by' => $admin->id,
                'verified_at' => now()->subHours(6),
            ]);

            OrderStatusHistory::create([
                'order_id' => $o2->id,
                'from_status' => null,
                'to_status' => Order::STATUS_WAITING_PAYMENT,
                'changed_by' => $rina->id,
                'note' => 'Pesanan dibuat, kuota 2 pcs dicadangkan.',
                'created_at' => now()->subHours(8),
            ]);

            OrderStatusHistory::create([
                'order_id' => $o2->id,
                'from_status' => Order::STATUS_WAITING_VERIFICATION,
                'to_status' => Order::STATUS_PAID,
                'changed_by' => $admin->id,
                'note' => 'Pembayaran diverifikasi & disetujui oleh Admin.',
                'created_at' => now()->subHours(6),
            ]);
        }
    }
}