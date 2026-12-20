<?php

namespace Tests\Unit;

use App\Models\Payment;
use App\Services\MidtransService;
use Tests\TestCase;

class MidtransSignatureTest extends TestCase
{
    public function test_verify_signature_key_accepts_valid_sha512_and_rejects_tampered_payload(): void
    {
        config()->set('midtrans.server_key', 'SB-Mid-server-TEST-UNIT-123');

        $service = new MidtransService();
        $orderId = 'PO-2026-099-1';
        $statusCode = '200';
        $grossAmount = '110000.00';
        $validSig = hash('sha512', $orderId . $statusCode . $grossAmount . 'SB-Mid-server-TEST-UNIT-123');

        $this->assertTrue($service->verifySignatureKey([
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => $validSig,
        ]));

        // Signature palsu ditolak
        $this->assertFalse($service->verifySignatureKey([
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => 'SIGNATURE_PALSU',
        ]));

        // Nominal dimanipulasi ditolak
        $this->assertFalse($service->verifySignatureKey([
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => '1000.00',
            'signature_key' => $validSig,
        ]));

        // Mendukung Signature Secret Key terpisah pada UI Midtrans terbaru
        config()->set('midtrans.signature_key', 'Mid-sig-SECRET-NEW-UI-999');
        $sigWithSecretKey = hash('sha512', $orderId . $statusCode . $grossAmount . 'Mid-sig-SECRET-NEW-UI-999');
        $this->assertTrue($service->verifySignatureKey([
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => $sigWithSecretKey,
        ]));
    }

    public function test_payment_model_midtrans_status_helpers_behave_accurately(): void
    {
        $pending = new Payment([
            'midtrans_order_id' => 'PO-2026-001-1',
            'snap_token' => 'snap-tok-abc',
            'status' => 'pending',
            'transaction_status' => 'pending',
        ]);
        $this->assertTrue($pending->isMidtransPending());
        $this->assertFalse($pending->isMidtransPaid());
        $this->assertFalse($pending->isMidtransFailed());

        $settled = new Payment([
            'midtrans_order_id' => 'PO-2026-001-1',
            'status' => 'settlement',
            'transaction_status' => 'settlement',
            'payment_type' => 'qris',
        ]);
        $this->assertTrue($settled->isMidtransPaid());
        $this->assertEquals('QRIS', $settled->paymentTypeLabel());

        $captureAccept = new Payment([
            'transaction_status' => 'capture',
            'fraud_status' => 'accept',
        ]);
        $this->assertTrue($captureAccept->isMidtransPaid());

        $captureChallenge = new Payment([
            'transaction_status' => 'capture',
            'fraud_status' => 'challenge',
        ]);
        $this->assertFalse($captureChallenge->isMidtransPaid());

        $denied = new Payment([
            'transaction_status' => 'deny',
            'status' => 'deny',
        ]);
        $this->assertTrue($denied->isMidtransFailed());
    }

    public function test_parse_wib_timestamp_returns_asia_jakarta_timezone(): void
    {
        $service = new MidtransService();
        $dt = $service->parseWibTimestamp('2026-12-20 14:35:00');

        $this->assertEquals('Asia/Jakarta', $dt->timezoneName);
        $this->assertEquals('2026-12-20 14:35:00', $dt->format('Y-m-d H:i:s'));
    }
}
