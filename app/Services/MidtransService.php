<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PoBatch;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MidtransService
{
    public function isConfigured(): bool
    {
        return filled(config('midtrans.server_key')) && filled(config('midtrans.client_key'));
    }

    /**
     * Buat Snap Token baru atau pakai kembali Snap Token aktif (AC-10, AC-11, AC-22, AC-36).
     *
     * @return array{payment: Payment, reused: bool}
     */
    public function createOrReuseSnapToken(Order $order): array
    {
        return DB::transaction(function () use ($order): array {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->with(['user', 'items', 'payments'])
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            // AC-36: Tolak pesanan non-Menunggu Pembayaran atau lewat tenggat TANPA memanggil Midtrans API
            if ($lockedOrder->status !== Order::STATUS_WAITING_PAYMENT) {
                throw new HttpException(422, 'Pembayaran hanya dapat dilakukan untuk pesanan berstatus Menunggu Pembayaran.');
            }

            if (now()->gt($lockedOrder->payment_deadline)) {
                throw new HttpException(422, 'Tenggat pembayaran 24 jam telah berakhir. Pesanan tidak dapat dibayar lagi.');
            }

            // AC-22 & BR-04 poin 3: Gunakan kembali snap_token pending yang masih aktif tanpa membuat transaksi ganda
            $existingPending = $lockedOrder->payments->first(fn (Payment $p) => $p->isMidtransPending());
            if ($existingPending) {
                return [
                    'payment' => $existingPending,
                    'reused' => true,
                ];
            }

            $serverKey = (string) config('midtrans.server_key');
            if ($serverKey === '') {
                throw new HttpException(503, 'Konfigurasi Midtrans Sandbox (MIDTRANS_SERVER_KEY) belum diatur pada file .env.');
            }

            // BR-04 poin 2 & AC-11: ID percobaan unik global {order_number}-{attempt}-{suffix}
            // agar tidak pernah bentrok ("Order ID Already Taken") walau DB lokal di-reset atau dipakai lintas laptop tim.
            $attempt = $lockedOrder->payments()->whereNotNull('midtrans_order_id')->count() + 1;
            $maxCollisionRetries = 3;
            $response = null;
            $midtransOrderId = '';

            for ($try = 1; $try <= $maxCollisionRetries; $try++) {
                $midtransOrderId = $this->generateUniqueMidtransOrderId($lockedOrder, $attempt);
                $payload = $this->buildSnapPayload($lockedOrder, $midtransOrderId);

                $response = $this->httpClient($serverKey)
                    ->asJson()
                    ->post((string) config('midtrans.snap_url'), $payload);

                if ($response->successful()) {
                    break;
                }

                if ($try < $maxCollisionRetries && $this->isOrderIdAlreadyTakenResponse($response)) {
                    Log::warning('Midtrans Snap order_id collision detected; retrying with fresh unique ID', [
                        'order_id' => $lockedOrder->id,
                        'collided_midtrans_order_id' => $midtransOrderId,
                        'retry' => $try,
                    ]);
                    continue;
                }

                break;
            }

            if (!$response || !$response->successful()) {
                Log::error('Midtrans Snap token request failed', [
                    'order_id' => $lockedOrder->id,
                    'midtrans_order_id' => $midtransOrderId,
                    'http_status' => $response?->status(),
                    'body' => $response?->json() ?? $response?->body(),
                ]);

                throw new HttpException(502, 'Gagal membuat sesi pembayaran Midtrans Sandbox. Silakan coba lagi.');
            }

            $body = $response->json();
            $snapToken = is_array($body) ? ($body['token'] ?? null) : null;
            $redirectUrl = is_array($body) ? ($body['redirect_url'] ?? null) : null;

            if (!is_string($snapToken) || trim($snapToken) === '') {
                Log::error('Midtrans Snap response missing token', [
                    'order_id' => $lockedOrder->id,
                    'midtrans_order_id' => $midtransOrderId,
                    'body' => $body,
                ]);

                throw new HttpException(502, 'Respons Midtrans tidak menyertakan Snap Token yang valid.');
            }

            $payment = $lockedOrder->payments()->create([
                'midtrans_order_id' => $midtransOrderId,
                'snap_token' => $snapToken,
                'snap_redirect_url' => $redirectUrl,
                'proof_path' => null,
                'amount' => (int) $lockedOrder->total_amount,
                'status' => Payment::TX_PENDING,
                'transaction_status' => Payment::TX_PENDING,
                'raw_payload' => $body,
            ]);

            return [
                'payment' => $payment,
                'reused' => false,
            ];
        });
    }

    /**
     * Proses server-to-server Webhook / Callback Midtrans (FR-05B: AC-12, AC-23, AC-35, AC-37).
     *
     * @return array{order: Order, payment: Payment, transaction_status: string, message: string, paid: bool}
     */
    public function handleNotification(array $payload, ?string $sourceIp = null): array
    {
        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $txStatus = (string) ($payload['transaction_status'] ?? '');
        $signatureKey = (string) ($payload['signature_key'] ?? '');

        if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $txStatus === '' || $signatureKey === '') {
            Log::warning('Midtrans webhook rejected: incomplete payload', [
                'ip' => $sourceIp,
                'order_id' => $orderId,
                'transaction_status' => $txStatus,
            ]);
            throw new HttpException(400, 'Payload notifikasi Midtrans tidak lengkap.');
        }

        // AC-35 & BR-04 poin 4: Wajib verifikasi SHA512 signature_key sebelum menyentuh DB
        if (!$this->verifySignatureKey($payload)) {
            Log::warning('Midtrans webhook rejected: invalid signature_key', [
                'ip' => $sourceIp,
                'order_id' => $orderId,
                'status_code' => $statusCode,
                'gross_amount' => $grossAmount,
                'transaction_status' => $txStatus,
            ]);
            throw new HttpException(403, 'Signature key Midtrans tidak valid.');
        }

        /** @var Payment|null $payment */
        $payment = Payment::query()
            ->where('midtrans_order_id', $orderId)
            ->first();

        if (!$payment) {
            Log::warning('Midtrans webhook rejected: payment record not found', [
                'ip' => $sourceIp,
                'midtrans_order_id' => $orderId,
                'transaction_status' => $txStatus,
            ]);
            throw new HttpException(404, 'Transaksi pembayaran Midtrans tidak ditemukan.');
        }

        return $this->applyGatewayStatus($payment, $payload, null, 'Webhook Midtrans', true);
    }

    /**
     * Sinkronisasi status pembayaran manual via Midtrans Get Status API (AC-36, AC-38).
     *
     * @return array{order: Order, payment: Payment, transaction_status: string, message: string, paid: bool}
     */
    public function syncOrderStatus(Order $order, ?User $actor = null): array
    {
        // AC-36: Tolak pesanan non-Menunggu Pembayaran TANPA memanggil Midtrans API
        if ($order->status !== Order::STATUS_WAITING_PAYMENT) {
            throw new HttpException(422, 'Cek status pembayaran hanya tersedia untuk pesanan berstatus Menunggu Pembayaran.');
        }

        /** @var Payment|null $latestPayment */
        $latestPayment = $order->payments()
            ->whereNotNull('midtrans_order_id')
            ->latest('id')
            ->first();

        if (!$latestPayment) {
            throw new HttpException(422, 'Belum ada transaksi Midtrans untuk pesanan ini. Klik tombol Bayar via Midtrans Demo terlebih dahulu.');
        }

        $serverKey = (string) config('midtrans.server_key');
        if ($serverKey === '') {
            throw new HttpException(503, 'Konfigurasi Midtrans Sandbox (MIDTRANS_SERVER_KEY) belum diatur pada file .env.');
        }

        $endpoint = rtrim((string) config('midtrans.core_api_url'), '/') . '/' . urlencode((string) $latestPayment->midtrans_order_id) . '/status';

        $response = $this->httpClient($serverKey)
            ->get($endpoint);

        // 404 dari Midtrans berarti pelanggan membuka pop-up Snap namun belum memilih kanal pembayaran
        if ($response->status() === 404) {
            return [
                'order' => $order->fresh(),
                'payment' => $latestPayment,
                'transaction_status' => Payment::TX_PENDING,
                'message' => 'Transaksi belum dipilih pada pop-up Midtrans. Klik Bayar via Midtrans Demo lalu selesaikan pembayaran di Sandbox Simulator.',
                'paid' => false,
            ];
        }

        if (!$response->successful()) {
            Log::error('Midtrans Get Status API failed', [
                'order_id' => $order->id,
                'midtrans_order_id' => $latestPayment->midtrans_order_id,
                'http_status' => $response->status(),
                'body' => $response->json() ?? $response->body(),
            ]);

            throw new HttpException(502, 'Gagal memeriksa status ke Midtrans Sandbox API. Coba beberapa saat lagi.');
        }

        $payload = $response->json();
        if (!is_array($payload)) {
            throw new HttpException(502, 'Respons status dari Midtrans tidak valid.');
        }

        // Beberapa respons 200 Midtrans tetap mengirim status_code 404 untuk transaksi belum dibuat
        if (($payload['status_code'] ?? null) === '404') {
            return [
                'order' => $order->fresh(),
                'payment' => $latestPayment,
                'transaction_status' => Payment::TX_PENDING,
                'message' => 'Transaksi belum tercatat di Midtrans. Silakan pilih metode pembayaran di pop-up Midtrans Demo.',
                'paid' => false,
            ];
        }

        return $this->applyGatewayStatus($latestPayment, $payload, $actor, 'Cek Status Pembayaran', false);
    }

    /**
     * Kontrak lintas anggota (BR-09 poin 2–3, AC-17, AC-28):
     * Dipanggil oleh AdminOrderController (Hilmi, T-11) sebelum membatalkan pesanan Menunggu Pembayaran.
     *
     * @return array{cancelled: bool, already_settled: bool, message: string}
     */
    public function cancelTransaction(Order $order, ?User $actor = null): array
    {
        /** @var Payment|null $latestPayment */
        $latestPayment = $order->payments()
            ->whereNotNull('midtrans_order_id')
            ->latest('id')
            ->first();

        if (!$latestPayment) {
            return [
                'cancelled' => true,
                'already_settled' => false,
                'message' => 'Belum ada transaksi Midtrans; pesanan aman dibatalkan.',
            ];
        }

        if ($latestPayment->isMidtransPaid()) {
            return [
                'cancelled' => false,
                'already_settled' => true,
                'message' => 'Pembatalan ditolak karena transaksi sudah tercatat lunas (settlement) di Midtrans.',
            ];
        }

        $serverKey = (string) config('midtrans.server_key');
        if ($serverKey === '') {
            throw new HttpException(503, 'Konfigurasi Midtrans Sandbox (MIDTRANS_SERVER_KEY) belum diatur pada file .env.');
        }

        $endpoint = rtrim((string) config('midtrans.core_api_url'), '/') . '/' . urlencode((string) $latestPayment->midtrans_order_id) . '/cancel';

        $response = $this->httpClient($serverKey)->send('POST', $endpoint);
        $body = $response->json();
        $statusCode = is_array($body) ? (string) ($body['status_code'] ?? $response->status()) : (string) $response->status();

        // Transaksi belum dibuat di Midtrans (404) -> aman dibatalkan (BR-09 poin 2)
        if ($response->status() === 404 || $statusCode === '404') {
            $latestPayment->update([
                'status' => Payment::TX_CANCEL,
                'transaction_status' => Payment::TX_CANCEL,
                'rejection_reason' => 'Dibatalkan oleh Admin sebelum pelanggan menyelesaikan pembayaran.',
                'raw_payload' => is_array($body) ? $body : $latestPayment->raw_payload,
            ]);

            return [
                'cancelled' => true,
                'already_settled' => false,
                'message' => 'Transaksi belum dibuat di Midtrans (404); pesanan aman dibatalkan.',
            ];
        }

        // Pembatalan berhasil di Midtrans (200)
        if ($response->successful() && $statusCode === '200') {
            $latestPayment->update([
                'status' => Payment::TX_CANCEL,
                'transaction_status' => Payment::TX_CANCEL,
                'rejection_reason' => 'Transaksi dibatalkan melalui Midtrans Cancel API oleh Admin.',
                'raw_payload' => is_array($body) ? $body : $latestPayment->raw_payload,
            ]);

            return [
                'cancelled' => true,
                'already_settled' => false,
                'message' => 'Transaksi berhasil dibatalkan melalui Midtrans Cancel API.',
            ];
        }

        // AC-28: Midtrans menolak pembatalan (412) — periksa status aktual (bisa jadi pelanggan sudah settlement!)
        if ($response->status() === 412 || $statusCode === '412') {
            $syncResult = $this->syncOrderStatus($order->fresh(), $actor);
            if ($syncResult['paid']) {
                return [
                    'cancelled' => false,
                    'already_settled' => true,
                    'message' => 'Pembatalan ditolak oleh Midtrans karena pembayaran ternyata sudah lunas (settlement). Status pesanan diperbarui menjadi Dibayar.',
                ];
            }

            if (in_array($syncResult['transaction_status'], [Payment::TX_CANCEL, Payment::TX_DENY, Payment::TX_EXPIRE], true)) {
                return [
                    'cancelled' => true,
                    'already_settled' => false,
                    'message' => 'Transaksi di Midtrans sudah nonaktif (' . $syncResult['transaction_status'] . '); pesanan aman dibatalkan.',
                ];
            }
        }

        Log::error('Midtrans Cancel API failed', [
            'order_id' => $order->id,
            'midtrans_order_id' => $latestPayment->midtrans_order_id,
            'http_status' => $response->status(),
            'body' => $body ?? $response->body(),
        ]);

        throw new HttpException(502, 'Gagal membatalkan transaksi ke Midtrans API. Status pesanan tidak diubah.');
    }

    /**
     * Terapkan payload status transaksi dari Midtrans (Get Status API / Webhook) secara atomik & idempoten.
     *
     * @return array{order: Order, payment: Payment, transaction_status: string, message: string, paid: bool}
     */
    public function applyGatewayStatus(
        Payment $payment,
        array $payload,
        ?User $actor = null,
        string $sourceLabel = 'Midtrans',
        bool $isWebhook = false
    ): array {
        $responseOrderId = (string) ($payload['order_id'] ?? '');
        if ($responseOrderId !== '' && $responseOrderId !== (string) $payment->midtrans_order_id) {
            Log::warning('Midtrans order_id mismatch on gateway update', [
                'expected' => $payment->midtrans_order_id,
                'received' => $responseOrderId,
                'source' => $sourceLabel,
            ]);
            throw new HttpException($isWebhook ? 400 : 422, 'ID transaksi Midtrans tidak sesuai dengan pesanan ini.');
        }

        $txStatus = strtolower((string) ($payload['transaction_status'] ?? 'pending'));
        $fraudStatus = isset($payload['fraud_status']) ? strtolower((string) $payload['fraud_status']) : null;
        $paymentType = isset($payload['payment_type']) ? (string) $payload['payment_type'] : $payment->payment_type;
        $transactionId = isset($payload['transaction_id']) ? (string) $payload['transaction_id'] : $payment->midtrans_transaction_id;

        return DB::transaction(function () use (
            $payment,
            $payload,
            $actor,
            $sourceLabel,
            $isWebhook,
            $txStatus,
            $fraudStatus,
            $paymentType,
            $transactionId
        ): array {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->with('items')
                ->whereKey($payment->order_id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            // AC-35 & BR-04 poin 2/4: Verifikasi kecocokan gross_amount terhadap snapshot total_amount
            if (isset($payload['gross_amount'])) {
                $receivedAmount = (int) round((float) $payload['gross_amount']);
                if ($receivedAmount !== (int) $lockedOrder->total_amount) {
                    Log::warning('Midtrans gross_amount mismatch rejected', [
                        'order_id' => $lockedOrder->id,
                        'midtrans_order_id' => $lockedPayment->midtrans_order_id,
                        'expected_amount' => $lockedOrder->total_amount,
                        'received_amount' => $receivedAmount,
                        'source' => $sourceLabel,
                    ]);
                    throw new HttpException($isWebhook ? 400 : 422, 'Nominal pembayaran dari Midtrans tidak cocok dengan total tagihan pesanan.');
                }
            }

            $isSettled = $txStatus === Payment::TX_SETTLEMENT
                || ($txStatus === Payment::TX_CAPTURE && $fraudStatus === 'accept');

            if ($isSettled) {
                $paidAt = $this->parseWibTimestamp($payload['settlement_time'] ?? $payload['transaction_time'] ?? null);

                // AC-37 / BR-04 poin 6 / BR-09 poin 5: Late Settlement pada pesanan Dibatalkan / Kedaluwarsa
                if (in_array($lockedOrder->status, [Order::STATUS_CANCELLED, Order::STATUS_EXPIRED], true)) {
                    $alreadyFlagged = (bool) $lockedPayment->is_late_settlement;

                    $lockedPayment->update([
                        'status' => Payment::TX_SETTLEMENT,
                        'transaction_status' => $txStatus,
                        'fraud_status' => $fraudStatus,
                        'payment_type' => $paymentType,
                        'midtrans_transaction_id' => $transactionId,
                        'paid_at' => $paidAt,
                        'is_late_settlement' => true,
                        'raw_payload' => $payload,
                    ]);

                    if (!$alreadyFlagged) {
                        Log::warning('Midtrans late settlement recorded for terminated order', [
                            'order_id' => $lockedOrder->id,
                            'order_number' => $lockedOrder->order_number,
                            'order_status' => $lockedOrder->status,
                            'midtrans_order_id' => $lockedPayment->midtrans_order_id,
                            'payment_type' => $paymentType,
                        ]);

                        OrderStatusHistory::create([
                            'order_id' => $lockedOrder->id,
                            'from_status' => $lockedOrder->status,
                            'to_status' => $lockedOrder->status,
                            'changed_by' => $actor?->id,
                            'note' => "Anomali Late Settlement ({$lockedPayment->midtrans_order_id}): pembayaran masuk setelah pesanan berstatus {$lockedOrder->statusLabel()}. Status & kuota tidak diubah; perlu tindak lanjut Admin.",
                        ]);
                    }

                    return [
                        'order' => $lockedOrder->fresh(),
                        'payment' => $lockedPayment->fresh(),
                        'transaction_status' => $txStatus,
                        'message' => 'Pembayaran diterima setelah pesanan berakhir (Late Settlement). Status pesanan & kuota tidak berubah dan telah dicatat untuk tindak lanjut Admin.',
                        'paid' => false,
                    ];
                }

                // AC-23: Idempotent update pada payment & order
                $lockedPayment->update([
                    'status' => Payment::TX_SETTLEMENT,
                    'transaction_status' => $txStatus,
                    'fraud_status' => $fraudStatus,
                    'payment_type' => $paymentType,
                    'midtrans_transaction_id' => $transactionId,
                    'paid_at' => $lockedPayment->paid_at ?: $paidAt,
                    'rejection_reason' => null,
                    'raw_payload' => $payload,
                ]);

                if ($lockedOrder->status === Order::STATUS_WAITING_PAYMENT) {
                    $lockedOrder->update([
                        'status' => Order::STATUS_PAID,
                        'paid_at' => $paidAt,
                    ]);

                    OrderStatusHistory::create([
                        'order_id' => $lockedOrder->id,
                        'from_status' => Order::STATUS_WAITING_PAYMENT,
                        'to_status' => Order::STATUS_PAID,
                        'changed_by' => $actor?->id,
                        'note' => "Pembayaran terkonfirmasi via Midtrans ({$lockedPayment->paymentTypeLabel()}) melalui {$sourceLabel}.",
                    ]);
                }

                return [
                    'order' => $lockedOrder->fresh(),
                    'payment' => $lockedPayment->fresh(),
                    'transaction_status' => $txStatus,
                    'message' => "Pembayaran berhasil diverifikasi ({$lockedPayment->paymentTypeLabel()}). Status pesanan kini Dibayar.",
                    'paid' => true,
                ];
            }

            if (in_array($txStatus, [Payment::TX_DENY, Payment::TX_CANCEL], true)) {
                $reason = (string) ($payload['status_message'] ?? "Percobaan pembayaran {$txStatus} di Midtrans.");
                $lockedPayment->update([
                    'status' => $txStatus,
                    'transaction_status' => $txStatus,
                    'fraud_status' => $fraudStatus,
                    'payment_type' => $paymentType,
                    'midtrans_transaction_id' => $transactionId,
                    'rejection_reason' => $reason,
                    'raw_payload' => $payload,
                ]);

                return [
                    'order' => $lockedOrder->fresh(),
                    'payment' => $lockedPayment->fresh(),
                    'transaction_status' => $txStatus,
                    'message' => 'Percobaan pembayaran sebelumnya dibatalkan/ditolak oleh Midtrans. Kuota pesanan tetap terjaga; silakan klik Bayar Ulang sebelum tenggat.',
                    'paid' => false,
                ];
            }

            if ($txStatus === Payment::TX_EXPIRE) {
                $lockedPayment->update([
                    'status' => Payment::TX_EXPIRE,
                    'transaction_status' => Payment::TX_EXPIRE,
                    'fraud_status' => $fraudStatus,
                    'payment_type' => $paymentType,
                    'midtrans_transaction_id' => $transactionId,
                    'rejection_reason' => 'Sesi pembayaran Midtrans telah kedaluwarsa.',
                    'raw_payload' => $payload,
                ]);

                // AC-12 & BR-03 poin 3-4: Lepas kuota tepat 1x bila order masih menunggu_pembayaran dan tidak ada attempt lain yang aktif/lunas
                if ($lockedOrder->status === Order::STATUS_WAITING_PAYMENT) {
                    $hasOtherActiveOrPaidAttempt = Payment::query()
                        ->where('order_id', $lockedOrder->id)
                        ->where('id', '!=', $lockedPayment->id)
                        ->whereIn('transaction_status', [Payment::TX_PENDING, Payment::TX_SETTLEMENT, Payment::TX_CAPTURE])
                        ->exists();

                    if (!$hasOtherActiveOrPaidAttempt && ($isWebhook || now()->gt($lockedOrder->payment_deadline))) {
                        $this->expireOrderAndReleaseQuota(
                            $lockedOrder,
                            "Pesanan kedaluwarsa ({$sourceLabel}: Midtrans expire). Kuota batch dikembalikan tepat satu kali."
                        );

                        return [
                            'order' => $lockedOrder->fresh(),
                            'payment' => $lockedPayment->fresh(),
                            'transaction_status' => $txStatus,
                            'message' => 'Pembayaran telah kedaluwarsa. Status pesanan menjadi Kedaluwarsa dan kuota batch dikembalikan tepat satu kali.',
                            'paid' => false,
                        ];
                    }
                }

                return [
                    'order' => $lockedOrder->fresh(),
                    'payment' => $lockedPayment->fresh(),
                    'transaction_status' => $txStatus,
                    'message' => 'Notifikasi kedaluwarsa diproses secara idempoten tanpa perubahan kuota tambahan.',
                    'paid' => false,
                ];
            }

            // AC-23 & BR-04 poin 5: Out-of-order pending diabaikan jika order sudah bukan Menunggu Pembayaran
            if ($lockedOrder->status === Order::STATUS_WAITING_PAYMENT && !$lockedPayment->isMidtransPaid()) {
                $lockedPayment->update([
                    'payment_type' => $paymentType,
                    'midtrans_transaction_id' => $transactionId,
                    'fraud_status' => $fraudStatus,
                    'raw_payload' => $payload,
                ]);
            }

            return [
                'order' => $lockedOrder->fresh(),
                'payment' => $lockedPayment->fresh(),
                'transaction_status' => $txStatus,
                'message' => 'Pembayaran masih berstatus Menunggu Pembayaran (Pending) di Midtrans. Selesaikan transfer/QRIS lalu klik Cek Status Pembayaran kembali.',
                'paid' => false,
            ];
        });
    }

    /**
     * Verifikasi SHA512 signature_key dari Midtrans Notification (AC-35).
     * Mendukung MIDTRANS_SIGNATURE_KEY (UI Midtrans terbaru) maupun MIDTRANS_SERVER_KEY (akun standar).
     */
    public function verifySignatureKey(array $payload): bool
    {
        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signatureKey = (string) ($payload['signature_key'] ?? '');

        if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $signatureKey === '') {
            return false;
        }

        $candidateKeys = array_values(array_unique(array_filter([
            trim((string) config('midtrans.signature_key')),
            trim((string) config('midtrans.server_key')),
        ], fn (string $k) => $k !== '')));

        if (empty($candidateKeys)) {
            return false;
        }

        foreach ($candidateKeys as $secretKey) {
            $expected = hash('sha512', $orderId . $statusCode . $grossAmount . $secretKey);
            if (hash_equals($expected, $signatureKey)) {
                return true;
            }
        }

        return false;
    }

    public function parseWibTimestamp(?string $timestamp): Carbon
    {
        if (filled($timestamp)) {
            try {
                return Carbon::parse($timestamp, 'Asia/Jakarta')->timezone('Asia/Jakarta');
            } catch (\Throwable) {
                // fallback ke waktu saat ini WIB
            }
        }

        return now('Asia/Jakarta');
    }

    /**
     * Lepas kuota dan tandai kedaluwarsa secara idempoten (digunakan Webhook expire & Scheduler fallback AC-12).
     */
    public function expireOrderIfOverdue(Order $order, string $reason): bool
    {
        return DB::transaction(function () use ($order, $reason): bool {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->with('items')
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status !== Order::STATUS_WAITING_PAYMENT || now()->lte($lockedOrder->payment_deadline)) {
                return false;
            }

            $this->expireOrderAndReleaseQuota($lockedOrder, $reason);

            return true;
        });
    }

    private function generateUniqueMidtransOrderId(Order $order, int $attempt): string
    {
        $prefix = "{$order->order_number}-{$attempt}-";
        $maxSuffixLen = max(6, 50 - strlen($prefix));

        do {
            $timeToken = Str::upper(base_convert((string) now()->getTimestamp(), 10, 36));
            $randomToken = Str::upper(Str::random(4));
            $suffix = substr($timeToken . $randomToken, -$maxSuffixLen);
            $candidate = $prefix . $suffix;
        } while (Payment::where('midtrans_order_id', $candidate)->exists());

        return $candidate;
    }

    private function isOrderIdAlreadyTakenResponse(Response $response): bool
    {
        if ($response->status() !== 400) {
            return false;
        }

        $body = $response->json();
        $haystack = is_array($body)
            ? strtolower(json_encode($body['error_messages'] ?? $body) ?: '')
            : strtolower($response->body());

        return str_contains($haystack, 'already been taken') || str_contains($haystack, 'already taken');
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSnapPayload(Order $order, string $midtransOrderId): array
    {
        $grossAmount = (int) $order->total_amount;
        $itemDetails = [];
        $itemsSum = 0;

        foreach ($order->items as $item) {
            $price = (int) $item->unit_price;
            $qty = (int) $item->quantity;
            $itemsSum += ($price * $qty);

            $label = trim("{$item->product_name_snapshot} ({$item->variant_name_snapshot})");
            $itemDetails[] = [
                'id' => 'VAR-' . $item->product_variant_id,
                'price' => $price,
                'quantity' => $qty,
                'name' => mb_substr($label, 0, 50),
            ];
        }

        if ((int) $order->shipping_cost > 0) {
            $shipping = (int) $order->shipping_cost;
            $itemsSum += $shipping;
            $itemDetails[] = [
                'id' => 'SHIPPING',
                'price' => $shipping,
                'quantity' => 1,
                'name' => mb_substr("Ongkir ({$order->courier})", 0, 50),
            ];
        }

        // Pastikan total item_details selalu presisi 100% sama dengan gross_amount (BR-06)
        if ($itemsSum !== $grossAmount || empty($itemDetails)) {
            $itemDetails = [[
                'id' => $order->order_number,
                'price' => $grossAmount,
                'quantity' => 1,
                'name' => mb_substr("Pesanan PO {$order->order_number}", 0, 50),
            ]];
        }

        $remainingMinutes = max(1, (int) now()->diffInMinutes($order->payment_deadline, false));

        return [
            'transaction_details' => [
                'order_id' => $midtransOrderId,
                'gross_amount' => $grossAmount,
            ],
            'item_details' => $itemDetails,
            'customer_details' => [
                'first_name' => mb_substr((string) $order->recipient_name, 0, 50),
                'email' => (string) ($order->user?->email ?: 'pelanggan@alaiya.id'),
                'phone' => (string) $order->recipient_phone,
                'shipping_address' => [
                    'first_name' => mb_substr((string) $order->recipient_name, 0, 50),
                    'phone' => (string) $order->recipient_phone,
                    'address' => mb_substr((string) $order->shipping_address, 0, 200),
                    'postal_code' => (string) $order->postal_code,
                    'country_code' => 'IDN',
                ],
            ],
            'expiry' => [
                'start_time' => now('Asia/Jakarta')->format('Y-m-d H:i:s O'),
                'unit' => 'minutes',
                'duration' => $remainingMinutes,
            ],
        ];
    }

    private function httpClient(string $serverKey): PendingRequest
    {
        $options = [
            // Paksa IPv4 agar DNS lookup cURL di Windows/ISP lokal tidak kena timeout IPv6 (cURL error 28)
            'force_ip_resolve' => 'v4',
        ];

        $caBundle = $this->resolveCaBundle();
        if ($caBundle !== null) {
            $options['verify'] = $caBundle;
        }

        return Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->connectTimeout(15)
            ->timeout(25)
            ->withOptions($options);
    }

    private function resolveCaBundle(): ?string
    {
        $configured = config('midtrans.ca_bundle');
        if (is_string($configured) && $configured !== '' && is_file($configured)) {
            return $configured;
        }

        // Jika php.ini sudah memiliki curl.cainfo / openssl.cafile yang valid, pakai default PHP
        $phpCurlCa = (string) ini_get('curl.cainfo');
        $phpOpensslCa = (string) ini_get('openssl.cafile');
        if (($phpCurlCa !== '' && is_file($phpCurlCa)) || ($phpOpensslCa !== '' && is_file($phpOpensslCa))) {
            return null;
        }

        // Fallback otomatis CA bundle sistem (mengatasi cURL error 60 bawaan XAMPP Windows tanpa mematikan SSL)
        foreach ([
            'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt',
            'C:/xampp/php/extras/ssl/cacert.pem',
            'C:/xampp/apache/bin/curl-ca-bundle.crt',
            base_path('vendor/composer/ca-bundle/res/cacert.pem'),
        ] as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function expireOrderAndReleaseQuota(Order $lockedOrder, string $reason): void
    {
        $batch = PoBatch::query()->whereKey($lockedOrder->po_batch_id)->lockForUpdate()->firstOrFail();
        $qty = $lockedOrder->totalQuantity();
        $batch->update(['allocated_units' => max(0, $batch->allocated_units - $qty)]);

        $prev = $lockedOrder->status;
        $lockedOrder->update([
            'status' => Order::STATUS_EXPIRED,
            'cancellation_reason' => $reason,
        ]);

        OrderStatusHistory::create([
            'order_id' => $lockedOrder->id,
            'from_status' => $prev,
            'to_status' => Order::STATUS_EXPIRED,
            'changed_by' => null,
            'note' => $reason,
        ]);
    }
}
