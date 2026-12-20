<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\MidtransService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MidtransPaymentController extends Controller
{
    public function __construct(
        private readonly MidtransService $midtransService
    ) {
    }

    /**
     * Generate atau pakai kembali Midtrans Snap Token untuk pesanan milik pelanggan (FR-05A).
     */
    public function createSnapToken(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        // BR-01 & AC-36: Hanya pemilik pesanan yang berhak meminta Snap Token
        abort_unless($order->user_id === $request->user()->id, 403);

        try {
            $result = $this->midtransService->createOrReuseSnapToken($order);
            $payment = $result['payment'];

            $payload = [
                'snap_token' => $payment->snap_token,
                'redirect_url' => $payment->snap_redirect_url,
                'midtrans_order_id' => $payment->midtrans_order_id,
                'gross_amount' => (int) $order->total_amount,
                'reused' => $result['reused'],
                'client_key' => (string) config('midtrans.client_key'),
            ];

            if ($request->expectsJson()) {
                return response()->json($payload);
            }

            if ($payment->snap_redirect_url) {
                return redirect()->away($payment->snap_redirect_url);
            }

            return back()->with('success', "Sesi pembayaran Midtrans ({$payment->midtrans_order_id}) siap digunakan.");
        } catch (HttpException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
            }

            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Tombol cadangan "Cek Status Pembayaran" via Get Status API Midtrans (AC-36, AC-38).
     */
    public function syncStatus(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        // BR-01 & AC-36: Hanya pemilik pesanan yang berhak mengecek status pembayaran
        abort_unless($order->user_id === $request->user()->id, 403);

        try {
            $result = $this->midtransService->syncOrderStatus($order, $request->user());

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $result['message'],
                    'order_status' => $result['order']->status,
                    'order_status_label' => $result['order']->statusLabel(),
                    'transaction_status' => $result['transaction_status'],
                    'paid' => $result['paid'],
                    'paid_at' => $result['order']->paid_at?->format('d M Y, H:i') . ($result['order']->paid_at ? ' WIB' : ''),
                ]);
            }

            $flashKey = $result['paid'] ? 'success' : 'error';
            if ($result['transaction_status'] === 'pending') {
                $flashKey = 'success';
            }

            return back()->with($flashKey, $result['message']);
        } catch (HttpException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
            }

            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Polling ringan status pesanan lokal (0 call ke Midtrans API) agar UI otomatis update
     * segera setelah Webhook Midtrans masuk di belakang layar.
     */
    public function status(Request $request, Order $order): JsonResponse
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        return response()->json([
            'order_status' => $order->status,
            'order_status_label' => $order->statusLabel(),
            'paid' => in_array($order->status, [
                Order::STATUS_PAID,
                Order::STATUS_IN_PRODUCTION,
                Order::STATUS_SHIPPED,
                Order::STATUS_COMPLETED,
            ], true),
            'paid_at' => $order->paid_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') . ($order->paid_at ? ' WIB' : ''),
        ]);
    }

    /**
     * Endpoint server-to-server Webhook / Callback Midtrans (FR-05B: AC-12, AC-23, AC-35, AC-37).
     */
    public function callback(Request $request): JsonResponse
    {
        try {
            $result = $this->midtransService->handleNotification($request->all(), $request->ip());

            return response()->json([
                'status' => 'ok',
                'message' => $result['message'],
                'order_number' => $result['order']->order_number,
                'order_status' => $result['order']->status,
                'transaction_status' => $result['transaction_status'],
            ], 200);
        } catch (HttpException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], $e->getStatusCode());
        }
    }
}
