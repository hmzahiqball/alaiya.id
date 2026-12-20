<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PoBatch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function index(Request $request): View
    {
        $cart = session('cart', ['batch_id' => null, 'items' => [], 'checkout_token' => null]);

        if (!empty($cart['items']) && empty($cart['checkout_token'])) {
            $cart['checkout_token'] = (string) Str::uuid();
            session(['cart' => $cart]);
        }

        $batch = $cart['batch_id'] ? PoBatch::with('product')->find($cart['batch_id']) : null;
        $subtotal = collect($cart['items'])->sum(fn ($i) => $i['unit_price'] * $i['quantity']);
        $totalQty = collect($cart['items'])->sum('quantity');
        $shippingCost = empty($cart['items']) ? 0 : OrderService::FLAT_SHIPPING_COST;

        return view('customer.checkout', [
            'cart' => $cart,
            'batch' => $batch,
            'subtotal' => $subtotal,
            'totalQty' => $totalQty,
            'shippingCost' => $shippingCost,
            'total' => $subtotal + $shippingCost,
            'user' => $request->user(),
        ]);
    }

    public function add(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'variant_id' => ['required', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $product = Product::with('openBatch')->findOrFail($data['product_id']);
        if (!$product->is_active) {
            return back()->with('error', 'Produk ini sedang tidak aktif di katalog.');
        }

        $batch = $product->openBatch;
        if (!$batch || $batch->status !== 'open') {
            return back()->with('error', 'Batch PO untuk produk ini sedang ditutup (AC-09).');
        }

        if (now()->lt($batch->start_at)) {
            return back()->with('error', 'Periode pemesanan Batch PO ini belum dimulai (AC-33).');
        }

        if (now()->gt($batch->end_at)) {
            return back()->with('error', 'Periode pemesanan Batch PO ini telah berakhir (AC-09).');
        }

        // AC-32: Varian warna yang dinonaktifkan tidak dapat dipesan
        $variant = ProductVariant::where('id', $data['variant_id'])
            ->where('product_id', $product->id)
            ->where('is_active', true)
            ->first();

        if (!$variant) {
            return back()->with('error', 'Varian warna yang dipilih sudah tidak aktif atau tidak tersedia (AC-32).');
        }

        $cart = session('cart', ['batch_id' => null, 'items' => [], 'checkout_token' => null]);

        // BR-06 & AC-09: Tolak tegas pencampuran barang dari 2 batch berbeda dalam 1 keranjang
        if (!empty($cart['items']) && $cart['batch_id'] && (int) $cart['batch_id'] !== $batch->id) {
            return redirect()->route('checkout.index')
                ->with('error', 'Satu pesanan PO hanya boleh memuat produk dari 1 batch yang sama (BR-06 / AC-09). Selesaikan pesanan ini atau kosongkan keranjang terlebih dahulu.');
        }

        $cart['batch_id'] = $batch->id;
        $existingQty = $cart['items'][$variant->id]['quantity'] ?? 0;
        $newQty = $existingQty + (int) $data['quantity'];

        $totalInCart = collect($cart['items'])->except($variant->id)->sum('quantity') + $newQty;
        if ($totalInCart > $batch->remainingQuota()) {
            return back()->with('error', 'Jumlah pesanan melebihi sisa kuota batch (' . $batch->remainingQuota() . ' pcs).');
        }

        $cart['items'][$variant->id] = [
            'variant_id' => $variant->id,
            'batch_id' => $batch->id,
            'product_name' => $product->name,
            'dimensions' => $product->dimensions,
            'variant_name' => $variant->color_name,
            'color_hex' => $variant->color_hex,
            'unit_price' => $product->price,
            'quantity' => $newQty,
        ];
        $cart['checkout_token'] = (string) Str::uuid();

        session(['cart' => $cart]);

        return redirect()->route('checkout.index')->with('success', 'Produk berhasil ditambahkan ke keranjang PO.');
    }

    public function updateQuantity(Request $request, int $variantId): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:0'],
        ]);

        $cart = session('cart', ['batch_id' => null, 'items' => [], 'checkout_token' => null]);
        if (!isset($cart['items'][$variantId])) {
            return redirect()->route('checkout.index');
        }

        $newQty = (int) $data['quantity'];
        if ($newQty === 0) {
            return $this->remove($variantId);
        }

        $batch = PoBatch::with('product')->find($cart['batch_id']);
        if (!$batch || !$batch->isAcceptingOrders()) {
            return back()->with('error', 'Batch PO sudah tidak menerima perubahan pesanan.');
        }

        $otherQty = collect($cart['items'])->except($variantId)->sum('quantity');
        if (($otherQty + $newQty) > $batch->remainingQuota()) {
            return back()->with('error', 'Jumlah total melebihi sisa kuota batch (' . $batch->remainingQuota() . ' pcs).');
        }

        $cart['items'][$variantId]['quantity'] = $newQty;
        $cart['checkout_token'] = (string) Str::uuid();
        session(['cart' => $cart]);

        return back()->with('success', 'Jumlah pesanan diperbarui.');
    }

    public function remove(int $variantId): RedirectResponse
    {
        $cart = session('cart', ['batch_id' => null, 'items' => [], 'checkout_token' => null]);
        unset($cart['items'][$variantId]);

        if (empty($cart['items'])) {
            session()->forget('cart');
        } else {
            $cart['checkout_token'] = (string) Str::uuid();
            session(['cart' => $cart]);
        }

        return back()->with('success', 'Item dihapus dari keranjang.');
    }

    public function clear(): RedirectResponse
    {
        session()->forget('cart');

        return redirect()->route('checkout.index')->with('success', 'Keranjang PO telah dikosongkan.');
    }

    public function store(Request $request, OrderService $orderService): RedirectResponse
    {
        $shipping = $request->validate([
            'recipient_name' => ['required', 'string', 'max:120'],
            'recipient_phone' => ['required', 'string', 'max:30'],
            'shipping_address' => ['required', 'string', 'max:500'],
            'postal_code' => ['required', 'string', 'max:20'],
            'courier' => ['required', 'string', 'in:JNE Reguler,J&T Express,SiCepat REG'],
            'checkout_token' => ['nullable', 'string', 'max:100'],
        ]);

        $cart = session('cart', []);
        $token = $request->input('checkout_token') ?: ($cart['checkout_token'] ?? null);

        // AC-34: Cegah pesanan ganda akibat klik tombol checkout 2x / request berulang
        if ($token && ($existingOrderId = session("processed_checkouts.{$token}"))) {
            $existingOrder = Order::where('id', $existingOrderId)
                ->where('user_id', $request->user()->id)
                ->first();

            if ($existingOrder) {
                session()->forget('cart');

                return redirect()->route('orders.show', $existingOrder)
                    ->with('success', "Pesanan {$existingOrder->order_number} sudah tercatat dengan status Menunggu Pembayaran.");
            }
        }

        $order = $orderService->createFromCart($request->user(), $cart, $shipping);

        if ($token) {
            session()->put("processed_checkouts.{$token}", $order->id);
        }
        session()->forget('cart');

        return redirect()->route('orders.show', $order)
            ->with('success', "Pesanan {$order->order_number} berhasil dibuat (status: Menunggu Pembayaran, kuota dicadangkan 24 jam).");
    }
}