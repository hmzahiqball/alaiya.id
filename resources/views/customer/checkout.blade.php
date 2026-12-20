@extends('layouts.app')

@section('title', 'Keranjang & Checkout PO — alaiya.id')

@section('content')
    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-8">
        {{-- Header Halaman & Badge Sisa Kuota Batch (Sesuai Figma Tampilan 7) --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h1 class="font-display font-bold text-2xl sm:text-3xl text-slate-900">Keranjang & Checkout PO</h1>
                <p class="text-sm text-slate-600 mt-1">Satu pesanan PO memuat produk dan varian dari satu batch yang sama (BR-06).</p>
            </div>
            @if($batch)
                <span class="inline-flex items-center self-start px-3.5 py-1.5 rounded-full bg-brand-soft text-brand text-xs font-semibold">
                    {{ $batch->title }} • Sisa Kuota: {{ $batch->remainingQuota() }} / {{ $batch->quota_total }} pcs
                </span>
            @endif
        </div>

        @if(empty($cart['items']))
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-12 text-center space-y-4">
                <div class="text-slate-600 text-sm">Keranjang Pre-Order Anda masih kosong.</div>
                <a href="{{ route('catalog.index') }}" class="inline-block px-6 py-3 rounded-lg bg-brand hover:bg-brand-dark text-white font-semibold text-sm transition">
                    Jelajahi Katalog PO
                </a>
            </div>
        @else
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                {{-- Kolom Kiri: Daftar Item & Form Alamat --}}
                <div class="lg:col-span-7 space-y-6">
                    {{-- 1. Kartu Item Pre-Order (Diluar form checkout utama agar form +/- tidak bertumpuk) --}}
                    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 class="font-display font-bold text-lg text-slate-900">Item Pre-Order (1 Batch per Pesanan)</h2>
                                @if($batch && $batch->product)
                                    <a href="{{ route('catalog.show', $batch->product) }}" class="text-xs font-medium text-brand hover:underline">
                                        + Tambah varian warna lain dari produk ini
                                    </a>
                                @endif
                            </div>

                            <form method="POST" action="{{ route('checkout.clear') }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs font-semibold text-rose-600 hover:text-rose-700 hover:underline">
                                    Kosongkan Keranjang
                                </button>
                            </form>
                        </div>

                        <div class="space-y-3">
                            @foreach($cart['items'] as $item)
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 rounded-xl bg-slate-50 border border-slate-200">
                                    <div class="flex items-center gap-3.5">
                                        <span class="w-9 h-9 rounded-lg border border-slate-300 flex-shrink-0 shadow-inner" style="background-color: {{ $item['color_hex'] }}"></span>
                                        <div>
                                            <div class="font-semibold text-sm text-slate-900">{{ $item['product_name'] }} — Varian: {{ $item['variant_name'] }}</div>
                                            <div class="text-xs text-slate-500 mt-0.5">
                                                {{ !empty($item['dimensions']) ? $item['dimensions'] . ' • ' : '' }}Rp {{ number_format($item['unit_price'], 0, ',', '.') }} / pcs
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex items-center justify-between sm:justify-end gap-4">
                                        {{-- Kontrol Kuantitas (- / +) --}}
                                        <div class="inline-flex items-center rounded-lg border border-slate-300 bg-white overflow-hidden">
                                            <form method="POST" action="{{ route('checkout.update-qty', $item['variant_id']) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="quantity" value="{{ $item['quantity'] - 1 }}">
                                                <button type="submit" class="px-2.5 py-1 text-sm font-bold text-slate-700 hover:bg-slate-100 transition" title="Kurangi">−</button>
                                            </form>

                                            <span class="px-3 py-1 text-xs font-semibold text-slate-900 border-x border-slate-200">
                                                {{ $item['quantity'] }} pcs
                                            </span>

                                            <form method="POST" action="{{ route('checkout.update-qty', $item['variant_id']) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="quantity" value="{{ $item['quantity'] + 1 }}">
                                                <button type="submit" class="px-2.5 py-1 text-sm font-bold text-slate-700 hover:bg-slate-100 transition" title="Tambah">+</button>
                                            </form>
                                        </div>

                                        <div class="text-right min-w-[95px]">
                                            <div class="font-semibold text-sm text-slate-900">
                                                Rp {{ number_format($item['unit_price'] * $item['quantity'], 0, ',', '.') }}
                                            </div>
                                            <a href="{{ route('checkout.remove', $item['variant_id']) }}" class="text-xs text-rose-600 hover:underline">Hapus</a>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- 2. Form Utama Data Penerima & Pengiriman --}}
                    <form id="checkout-form" method="POST" action="{{ route('checkout.store') }}" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-4">
                        @csrf
                        <input type="hidden" name="checkout_token" value="{{ $cart['checkout_token'] ?? '' }}">

                        <h2 class="font-display font-bold text-lg text-slate-900">Data Penerima & Alamat Pengiriman</h2>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="chk_name" class="block text-xs font-semibold text-slate-700 mb-1">Nama Penerima</label>
                                <input id="chk_name" name="recipient_name" type="text" value="{{ old('recipient_name', $user->name) }}" required
                                       class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand">
                            </div>
                            <div>
                                <label for="chk_phone" class="block text-xs font-semibold text-slate-700 mb-1">Nomor Telepon / WA</label>
                                <input id="chk_phone" name="recipient_phone" type="text" value="{{ old('recipient_phone', $user->phone) }}" placeholder="0812-xxxx-xxxx" required
                                       class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand">
                            </div>
                        </div>

                        <div>
                            <label for="chk_address" class="block text-xs font-semibold text-slate-700 mb-1">Alamat Lengkap</label>
                            <textarea id="chk_address" name="shipping_address" rows="3" placeholder="Nama jalan, nomor rumah, RT/RW, kelurahan, kecamatan, kota/kabupaten..." required
                                      class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand">{{ old('shipping_address', $user->address) }}</textarea>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="chk_postal" class="block text-xs font-semibold text-slate-700 mb-1">Kode Pos</label>
                                <input id="chk_postal" name="postal_code" type="text" value="{{ old('postal_code', $user->postal_code) }}" placeholder="40153" required
                                       class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand">
                            </div>
                            <div>
                                <label for="chk_courier" class="block text-xs font-semibold text-slate-700 mb-1">Kurir & Ongkir Tetap</label>
                                <select id="chk_courier" name="courier" class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand">
                                    @foreach(['JNE Reguler', 'J&T Express', 'SiCepat REG'] as $cOption)
                                        <option value="{{ $cOption }}" {{ old('courier') === $cOption ? 'selected' : '' }}>
                                            {{ $cOption }} — Rp {{ number_format($shippingCost, 0, ',', '.') }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </form>
                </div>

                {{-- Kolom Kanan: Kartu Ringkasan Tagihan --}}
                <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-5 lg:sticky lg:top-28">
                    <h2 class="font-display font-bold text-xl text-slate-900">Ringkasan Tagihan</h2>

                    <div class="space-y-2.5 text-sm border-b border-slate-200 pb-4">
                        <div class="flex justify-between text-slate-600">
                            <span>Subtotal Barang ({{ $totalQty ?? collect($cart['items'])->sum('quantity') }} pcs)</span>
                            <span class="font-medium text-slate-900">Rp {{ number_format($subtotal, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex justify-between text-slate-600">
                            <span>Ongkos Kirim (Flat)</span>
                            <span class="font-medium text-slate-900">Rp {{ number_format($shippingCost, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex justify-between text-base font-bold text-slate-900 pt-2">
                            <span>Total Pembayaran</span>
                            <span class="text-brand text-lg">Rp {{ number_format($total, 0, ',', '.') }}</span>
                        </div>
                    </div>

                    <div class="rounded-xl bg-brand-soft border border-slate-200 p-3.5 text-xs text-slate-700 space-y-1 leading-relaxed">
                        <div class="font-semibold text-brand">Reservasi Kuota & Tenggat Bayar 24 Jam (BR-03 / BR-04)</div>
                        <p>Menekan tombol konfirmasi akan langsung mencadangkan kuota batch dan membuat pesanan berstatus <strong>Menunggu Pembayaran</strong>.</p>
                    </div>

                    <button id="btn-submit-checkout"
                            type="submit"
                            form="checkout-form"
                            class="w-full py-3.5 rounded-lg bg-brand hover:bg-brand-dark text-white font-semibold text-sm transition shadow-sm disabled:opacity-60 disabled:cursor-not-allowed">
                        Konfirmasi Pesanan PO
                    </button>
                </div>
            </div>

            {{-- Script Anti Double-Click di Sisi Browser (Pelengkap AC-34) --}}
            <script>
                const checkoutForm = document.getElementById('checkout-form');
                const submitBtn = document.getElementById('btn-submit-checkout');
                if (checkoutForm && submitBtn) {
                    checkoutForm.addEventListener('submit', function () {
                        submitBtn.disabled = true;
                        submitBtn.textContent = 'Memproses Pesanan PO...';
                    });
                }
            </script>
        @endif
    </section>
@endsection