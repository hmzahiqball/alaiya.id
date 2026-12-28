<?php

use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ProductBatchController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerOrderController;
use App\Http\Controllers\MidtransPaymentController;
use Illuminate\Support\Facades\Route;

// Public routes
Route::get('/', [CatalogController::class, 'home'])->name('home');
Route::get('/katalog', [CatalogController::class, 'index'])->name('catalog.index');
Route::get('/produk/{product:slug}', [CatalogController::class, 'show'])->name('catalog.show');
Route::get('/tentang', [CatalogController::class, 'about'])->name('about');
Route::get('/panduan', [CatalogController::class, 'guide'])->name('guide');

// Midtrans Server-to-Server Webhook (BR-01, FR-05B: tanpa session auth & tanpa CSRF, wajib SHA512 signature_key)
Route::post('/midtrans/callback', [MidtransPaymentController::class, 'callback'])->name('midtrans.callback');

// Auth routes
Route::middleware('guest')->group(function () {
    Route::get('/masuk', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/masuk', [AuthController::class, 'login'])->name('login.post');
    Route::get('/daftar', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/daftar', [AuthController::class, 'register'])->name('register.post');
});
Route::post('/keluar', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Customer authenticated routes
Route::middleware('auth')->group(function () {
    Route::get('/profil', [AuthController::class, 'editProfile'])->name('profile.edit');
    Route::put('/profil', [AuthController::class, 'updateProfile'])->name('profile.update');

    Route::get('/keranjang', [CheckoutController::class, 'index'])->name('checkout.index');
    Route::post('/keranjang/tambah', [CheckoutController::class, 'add'])->name('checkout.add');
    Route::patch('/keranjang/item/{variantId}', [CheckoutController::class, 'updateQuantity'])->name('checkout.update-qty');
    Route::get('/keranjang/hapus/{variantId}', [CheckoutController::class, 'remove'])->name('checkout.remove');
    Route::delete('/keranjang', [CheckoutController::class, 'clear'])->name('checkout.clear');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');

    Route::get('/pesanan-saya', [CustomerOrderController::class, 'index'])->name('orders.index');
    Route::get('/pesanan-saya/{order}', [CustomerOrderController::class, 'show'])->name('orders.show');
    Route::get('/pesanan-saya/{order}/status', [MidtransPaymentController::class, 'status'])->name('orders.status');
    Route::post('/pesanan-saya/{order}/bayar', [MidtransPaymentController::class, 'createSnapToken'])->name('orders.pay');
    Route::post('/pesanan-saya/{order}/cek-pembayaran', [MidtransPaymentController::class, 'syncStatus'])->name('orders.sync-payment');
    Route::post('/pesanan-saya/{order}/terima', [CustomerOrderController::class, 'confirmReceipt'])->name('orders.receive');
    Route::post('/pesanan-saya/{order}/bukti', [CustomerOrderController::class, 'uploadProof'])->name('orders.proof');
    Route::get('/pembayaran/{payment}/bukti', [CustomerOrderController::class, 'proofFile'])->name('payments.proof');

    Route::get('/live-chat', [ChatController::class, 'index'])->name('chat.index');
    Route::get('/live-chat/messages', [ChatController::class, 'pollMessages'])->name('chat.messages');
    Route::post('/live-chat', [ChatController::class, 'send'])->name('chat.send');

});

// Admin operational routes (BR-01)
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/produk', [ProductBatchController::class, 'index'])->name('products.index');
    Route::post('/produk', [ProductBatchController::class, 'storeProduct'])->name('products.store');
    Route::put('/produk/{product}', [ProductBatchController::class, 'updateProduct'])->name('products.update');
    Route::patch('/produk/{product}/toggle', [ProductBatchController::class, 'toggleProduct'])->name('products.toggle');
    Route::post('/produk/{product}/varian', [ProductBatchController::class, 'storeVariant'])->name('variants.store');
    Route::put('/varian/{variant}', [ProductBatchController::class, 'updateVariant'])->name('variants.update');
    Route::patch('/varian/{variant}/toggle', [ProductBatchController::class, 'toggleVariant'])->name('variants.toggle');

    Route::post('/batch', [ProductBatchController::class, 'storeBatch'])->name('batches.store');
    Route::patch('/batch/{batch}', [ProductBatchController::class, 'updateBatch'])->name('batches.update');
    Route::patch('/batch/{batch}/tutup', [ProductBatchController::class, 'closeBatch'])->name('batches.close');

    Route::post('/batch/{batch}/mulai-produksi', [AdminOrderController::class, 'startBatchProduction'])->name('batches.start-production');
    Route::get('/pesanan', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::post('/pesanan/{order}/pembayaran/{payment}/setujui', [AdminOrderController::class, 'approve'])->name('orders.approve');
    Route::post('/pesanan/{order}/pembayaran/{payment}/tolak', [AdminOrderController::class, 'reject'])->name('orders.reject');
    Route::post('/pesanan/{order}/status', [AdminOrderController::class, 'advance'])->name('orders.advance');
    Route::post('/pesanan/{order}/batal', [AdminOrderController::class, 'cancel'])->name('orders.cancel');

    Route::get('/chat', [ChatController::class, 'adminIndex'])->name('chat.index');
    Route::get('/chat/inbox', [ChatController::class, 'adminPollInbox'])->name('chat.inbox');
    Route::get('/chat/{conversation}/messages', [ChatController::class, 'adminPollMessages'])->name('chat.messages');
    Route::post('/chat/{conversation}', [ChatController::class, 'adminSend'])->name('chat.send');

    Route::get('/laporan', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/laporan/ekspor-penjualan', [ReportController::class, 'exportSales'])->name('reports.export-sales');
    Route::get('/laporan/ekspor-kuota', [ReportController::class, 'exportQuota'])->name('reports.export-quota');
});
