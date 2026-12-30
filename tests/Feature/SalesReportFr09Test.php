<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PoBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;
use ZipArchive;

class SalesReportFr09Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_ac19_admin_filters_batch_and_date_then_exports_identical_xlsx_with_separate_shipping(): void
    {
        $admin = User::where('email', 'admin@alaiya.id')->firstOrFail();
        $customer = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
        $batch = PoBatch::firstOrFail();

        // Bersihkan order seeder agar angka uji terisolasi 100% sesuai skenario AC-19
        Order::query()->delete();

        $paid1 = $this->createOrderWithPayment($customer, $batch, 'PO-RPT-001', Order::STATUS_PAID, 100000, 12000, '2026-12-05 10:00:00', Payment::TX_SETTLEMENT);
        $paid2 = $this->createOrderWithPayment($customer, $batch, 'PO-RPT-002', Order::STATUS_COMPLETED, 150000, 15000, '2026-12-10 14:30:00', Payment::TX_CAPTURE, 'accept');
        $this->createOrderWithPayment($customer, $batch, 'PO-RPT-EXP', Order::STATUS_EXPIRED, 200000, 20000, null, Payment::TX_EXPIRE);
        $this->createOrderWithPayment($customer, $batch, 'PO-RPT-WAIT', Order::STATUS_WAITING_PAYMENT, 300000, 25000, null, Payment::TX_PENDING);

        $query = [
            'batch_id' => $batch->id,
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-14',
        ];

        // 1. Tampilan web memuat tepat 2 pesanan, subtotal 250.000, ongkir 27.000 terpisah
        $this->actingAs($admin)
            ->get(route('admin.reports.index', $query))
            ->assertOk()
            ->assertSee('2 Pesanan')
            ->assertSee('Rp 250.000')
            ->assertSee('Rp 27.000')
            ->assertSee($paid1->order_number)
            ->assertSee($paid2->order_number)
            ->assertDontSee('PO-RPT-EXP')
            ->assertDontSee('PO-RPT-WAIT');

        // 2. Ekspor .xlsx valid dan memuat data + total yang identik
        $response = $this->actingAs($admin)
            ->get(route('admin.reports.export-sales', $query))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $rows = $this->parseXlsxRows($response->getContent());
        $dataOrderNumbers = array_column(array_slice($rows, 1, 2), 0);

        $this->assertContains('PO-RPT-001', $dataOrderNumbers);
        $this->assertContains('PO-RPT-002', $dataOrderNumbers);
        $this->assertCount(5, $rows); // 1 header + 2 data + 1 baris kosong + 1 ringkasan

        $summaryRow = $rows[4];
        $this->assertSame('Jumlah Pesanan: 2', $summaryRow[1]);
        $this->assertSame('250000', (string) $summaryRow[6]); // Subtotal barang (tanpa ongkir)
        $this->assertSame('27000', (string) $summaryRow[7]);  // Ongkir terpisah
    }

    public function test_ac20_customer_gets_403_and_guest_redirects_to_login_on_report_and_export(): void
    {
        $customer = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();

        // Guest diarahkan ke login
        $this->get(route('admin.reports.index'))->assertRedirect(route('login'));
        $this->get(route('admin.reports.export-sales'))->assertRedirect(route('login'));

        // Pelanggan login ditolak 403 dan tidak menerima file .xlsx
        $this->actingAs($customer)
            ->get(route('admin.reports.index'))
            ->assertForbidden();

        $exportResponse = $this->actingAs($customer)
            ->get(route('admin.reports.export-sales'))
            ->assertForbidden();

        $this->assertNotSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $exportResponse->headers->get('Content-Type')
        );
    }

    public function test_ac29_wib_date_boundaries_include_start_and_end_of_day_and_exclude_next_minute(): void
    {
        $admin = User::where('email', 'admin@alaiya.id')->firstOrFail();
        $customer = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
        $batch = PoBatch::firstOrFail();

        Order::query()->delete();

        $this->createOrderWithPayment($customer, $batch, 'PO-WIB-A', Order::STATUS_PAID, 50000, 10000, '2026-12-01 00:00:00', Payment::TX_SETTLEMENT);
        $this->createOrderWithPayment($customer, $batch, 'PO-WIB-B', Order::STATUS_PAID, 75000, 12000, '2026-12-14 23:59:00', Payment::TX_SETTLEMENT);
        $this->createOrderWithPayment($customer, $batch, 'PO-WIB-C', Order::STATUS_PAID, 90000, 15000, '2026-12-15 00:01:00', Payment::TX_SETTLEMENT);

        $query = ['date_from' => '2026-12-01', 'date_to' => '2026-12-14'];

        $this->actingAs($admin)
            ->get(route('admin.reports.index', $query))
            ->assertOk()
            ->assertSee('2 Pesanan')
            ->assertSee('Rp 125.000')
            ->assertSee('PO-WIB-A')
            ->assertSee('PO-WIB-B')
            ->assertDontSee('PO-WIB-C');

        $response = $this->actingAs($admin)
            ->get(route('admin.reports.export-sales', $query))
            ->assertOk();

        $rows = $this->parseXlsxRows($response->getContent());
        $exportedNumbers = array_column(array_slice($rows, 1, 2), 0);

        $this->assertContains('PO-WIB-A', $exportedNumbers);
        $this->assertContains('PO-WIB-B', $exportedNumbers);
        $this->assertNotContains('PO-WIB-C', $exportedNumbers);
        $this->assertSame('125000', (string) $rows[4][6]);
    }

    public function test_ac30_order_with_multiple_payments_and_duplicate_settlement_is_counted_once(): void
    {
        $admin = User::where('email', 'admin@alaiya.id')->firstOrFail();
        $customer = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
        $batch = PoBatch::firstOrFail();

        Order::query()->delete();

        $order = $this->createOrderWithPayment($customer, $batch, 'PO-DUP-001', Order::STATUS_PAID, 98000, 12000, '2026-12-10 11:00:00', Payment::TX_DENY);

        // Percobaan kedua settlement + simulasi catatan settlement ganda
        Payment::create([
            'order_id' => $order->id,
            'midtrans_order_id' => 'ALAIYA-DUP-2',
            'amount' => 110000,
            'status' => Payment::TX_SETTLEMENT,
            'transaction_status' => Payment::TX_SETTLEMENT,
            'paid_at' => Carbon::parse('2026-12-10 11:00:00', 'Asia/Jakarta'),
        ]);
        Payment::create([
            'order_id' => $order->id,
            'midtrans_order_id' => 'ALAIYA-DUP-3',
            'amount' => 110000,
            'status' => Payment::TX_SETTLEMENT,
            'transaction_status' => Payment::TX_SETTLEMENT,
            'paid_at' => Carbon::parse('2026-12-10 11:01:00', 'Asia/Jakarta'),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('1 Pesanan')
            ->assertSee('Rp 98.000')
            ->assertSee('Rp 12.000');

        $response = $this->actingAs($admin)
            ->get(route('admin.reports.export-sales'))
            ->assertOk();

        $rows = $this->parseXlsxRows($response->getContent());
        $this->assertCount(4, $rows); // 1 header + 1 order + 1 kosong + 1 ringkasan
        $this->assertSame('Jumlah Pesanan: 1', $rows[3][1]);
        $this->assertSame('98000', (string) $rows[3][6]);
        $this->assertSame('12000', (string) $rows[3][7]);
    }

    private function createOrderWithPayment(
        User $customer,
        PoBatch $batch,
        string $orderNumber,
        string $status,
        int $subtotal,
        int $shippingCost,
        ?string $paidAtWib,
        string $txStatus,
        ?string $fraudStatus = null
    ): Order {
        $paidAt = $paidAtWib !== null
            ? Carbon::parse($paidAtWib, 'Asia/Jakarta')->timezone((string) config('app.timezone', 'Asia/Jakarta'))
            : null;

        $order = Order::create([
            'order_number' => $orderNumber,
            'user_id' => $customer->id,
            'po_batch_id' => $batch->id,
            'recipient_name' => $customer->name,
            'recipient_phone' => '081234567890',
            'shipping_address' => 'Jl. Gegerkalong Hilir No. 45, Bandung',
            'postal_code' => '40153',
            'courier' => 'JNE Reguler',
            'shipping_cost' => $shippingCost,
            'subtotal' => $subtotal,
            'total_amount' => $subtotal + $shippingCost,
            'payment_deadline' => now()->addDay(),
            'paid_at' => $paidAt,
            'status' => $status,
        ]);

        Payment::create([
            'order_id' => $order->id,
            'midtrans_order_id' => 'ALAIYA-' . $orderNumber . '-1',
            'amount' => $subtotal + $shippingCost,
            'status' => $txStatus,
            'transaction_status' => $txStatus,
            'fraud_status' => $fraudStatus,
            'paid_at' => $paidAt,
        ]);

        return $order;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function parseXlsxRows(string $binary): array
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'test_xlsx_');
        file_put_contents($tmpFile, $binary);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmpFile) === true);
        $xmlString = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($tmpFile);

        $this->assertIsString($xmlString);
        $xml = simplexml_load_string($xmlString);
        $rows = [];

        foreach ($xml->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $cell) {
                $cells[] = isset($cell->is->t) ? (string) $cell->is->t : (string) $cell->v;
            }
            $rows[] = $cells;
        }

        return $rows;
    }
}