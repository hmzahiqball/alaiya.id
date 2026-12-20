@extends('layouts.app')

@section('title', 'Tracking ' . $order->order_number . ' — alaiya.id')

@section('content')
    @php
        $steps = \App\Models\Order::TRACKING_STEPS;
        $keys = array_keys($steps);
        $mappedStatus = in_array($order->status, [\App\Models\Order::STATUS_WAITING_VERIFICATION, \App\Models\Order::STATUS_NEEDS_REVISION], true)
            ? \App\Models\Order::STATUS_WAITING_PAYMENT
            : $order->status;
        $currentIdx = array_search($mappedStatus, $keys, true);

        $badgeClass = match ($order->status) {
            \App\Models\Order::STATUS_COMPLETED => 'bg-emerald-600 text-white',
            \App\Models\Order::STATUS_CANCELLED, \App\Models\Order::STATUS_EXPIRED => 'bg-rose-600 text-white',
            default => 'bg-brand text-white',
        };
    @endphp

    <section class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-8">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <a href="{{ route('orders.index') }}" class="text-xs font-semibold text-brand hover:underline">← Kembali ke Daftar Pesanan</a>
                <h1 class="font-display font-bold text-3xl text-zinc-900 mt-1">Pesanan {{ $order->order_number }}</h1>
                <p class="text-sm text-zinc-600">
                    {{ $order->batch->title }} • Dibuat {{ $order->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                </p>
            </div>
            <span class="px-4 py-1.5 rounded-full text-sm font-semibold self-start sm:self-auto {{ $badgeClass }}">
                {{ $order->statusLabel() }}
            </span>
        </div>

        {{-- 5-Step Progress Bar (Skema Midtrans) --}}
        <div class="bg-white rounded-2xl border border-zinc-200 p-5 overflow-x-auto space-y-4">
            <div class="flex items-center justify-between gap-2 min-w-[600px]">
                @foreach($steps as $key => $label)
                    @php
                        $idx = array_search($key, $keys, true);
                        $active = !$order->isTerminated() && $currentIdx !== false && $idx <= $currentIdx;
                    @endphp
                    <span class="px-3.5 py-1.5 rounded-full text-xs font-semibold {{ $active ? 'bg-brand text-white' : 'bg-zinc-100 text-zinc-500' }}">
                        {{ $label }}
                    </span>
                @endforeach
            </div>

            @if($order->isTerminated())
                <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900 space-y-1">
                    <div class="font-semibold">
                        Pesanan {{ $order->statusLabel() }}
                    </div>
                    <p class="text-xs text-rose-800">
                        Alasan: {{ $order->cancellation_reason ?: 'Pesanan tidak dapat dilanjutkan.' }}
                    </p>
                </div>
            @endif
        </div>

        {{-- Tombol Konfirmasi Pesanan Diterima (HANYA tampil saat status = dikirim) --}}
        @if($order->canConfirmReceipt())
            <div class="bg-emerald-50 rounded-2xl border border-emerald-200 p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="space-y-1">
                    <h2 class="font-display font-bold text-lg text-emerald-950">Pesanan Anda Sedang Dikirim</h2>
                    <p class="text-sm text-emerald-900">
                        Sudah menerima paket dengan baik? Klik tombol di samping untuk menyelesaikan pesanan ini.
                    </p>
                </div>
                <form method="POST" action="{{ route('orders.receive', $order) }}" class="shrink-0">
                    @csrf
                    <button type="submit"
                            class="px-5 py-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition shadow-sm">
                        Pesanan Diterima
                    </button>
                </form>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
            <div class="lg:col-span-7 space-y-6">
                {{-- Kotak Tagihan & Placeholder Midtrans Snap (Status Menunggu Pembayaran) --}}
                @if($order->isWaitingPayment())
                    <div class="bg-white rounded-2xl border border-zinc-200 p-6 space-y-4">
                        <h2 class="font-display font-bold text-lg text-zinc-900">Ringkasan Tagihan & Pembayaran</h2>
                        <div class="rounded-xl bg-zinc-50 border border-zinc-200 p-4 text-sm space-y-1.5">
                            <div class="flex justify-between">
                                <span class="text-zinc-500">Subtotal Produk</span>
                                <span class="font-medium text-zinc-900">Rp {{ number_format($order->subtotal, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-zinc-500">Ongkos Kirim ({{ $order->courier }})</span>
                                <span class="font-medium text-zinc-900">Rp {{ number_format($order->shipping_cost, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex justify-between pt-2 border-t border-zinc-200">
                                <span class="font-semibold text-zinc-900">Total Tagihan</span>
                                <span class="font-bold text-brand">Rp {{ number_format($order->total_amount, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex justify-between pt-1">
                                <span class="text-zinc-500">Tenggat Pembayaran</span>
                                <span class="font-semibold text-amber-700">
                                    {{ $order->payment_deadline->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                </span>
                            </div>
                        </div>

                        {{-- =====================================================================
                             TODO PUTRA (T-08 / FR-05A — Midtrans Snap Sandbox Integration):
                             Pasang tombol "Bayar Sekarang" (POST create Snap Token + snap.pay)
                             dan tombol "Cek Status Pembayaran" di dalam blok di bawah ini.
                             ===================================================================== --}}
                        <div id="midtrans-snap-placeholder" class="rounded-xl border border-dashed border-brand/40 bg-brand-soft/40 p-4 text-xs text-zinc-700 space-y-1">
                            <div class="font-semibold text-brand">Pembayaran Online via Midtrans Snap</div>
                            <p>Silakan selesaikan pembayaran sebelum tenggat waktu di atas agar kuota PO Anda tetap aman. Tombol pembayaran Midtrans Snap akan muncul di area ini.</p>
                        </div>
                    </div>
                @endif

                {{-- Rincian Item Pesanan --}}
                <div class="bg-white rounded-2xl border border-zinc-200 p-6 space-y-4">
                    <h2 class="font-display font-bold text-lg text-zinc-900">Rincian Item Pesanan</h2>
                    <div class="divide-y divide-zinc-100 text-sm">
                        @foreach($order->items as $item)
                            <div class="py-3 flex items-center justify-between gap-4">
                                <div>
                                    <div class="font-semibold text-zinc-900">{{ $item->product_name_snapshot }}</div>
                                    <div class="text-xs text-zinc-500">
                                        Varian: {{ $item->variant_name_snapshot }} • {{ $item->quantity }} pcs × Rp {{ number_format($item->unit_price, 0, ',', '.') }}
                                    </div>
                                </div>
                                <div class="font-semibold text-zinc-900">
                                    Rp {{ number_format($item->line_total, 0, ',', '.') }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="pt-3 border-t border-zinc-200 text-sm space-y-1">
                        <div class="flex justify-between text-zinc-600">
                            <span>Subtotal</span>
                            <span>Rp {{ number_format($order->subtotal, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex justify-between text-zinc-600">
                            <span>Ongkos Kirim</span>
                            <span>Rp {{ number_format($order->shipping_cost, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex justify-between font-bold text-zinc-900 pt-1">
                            <span>Total</span>
                            <span class="text-brand">Rp {{ number_format($order->total_amount, 0, ',', '.') }}</span>
                        </div>
                    </div>
                </div>

                {{-- Informasi Pengiriman & Resi --}}
                <div class="bg-white rounded-2xl border border-zinc-200 p-6 space-y-2 text-sm">
                    <h2 class="font-display font-bold text-lg text-zinc-900">Informasi Pengiriman & Resi</h2>
                    <p class="text-zinc-600">
                        {{ $order->recipient_name }} ({{ $order->recipient_phone }}) — {{ $order->shipping_address }}, {{ $order->postal_code }}
                    </p>
                    <p class="font-medium text-zinc-900">
                        Kurir: <span class="font-semibold">{{ $order->courier }}</span> • No. Resi:
                        <span class="text-brand font-bold">{{ $order->tracking_number ?: 'Menunggu pengiriman oleh Admin' }}</span>
                    </p>
                </div>
            </div>

            {{-- Riwayat Perubahan Status (Audit Trail) --}}
            <div class="lg:col-span-5 bg-white rounded-2xl border border-zinc-200 p-6 space-y-4">
                <h2 class="font-display font-bold text-lg text-zinc-900">Riwayat Perubahan Status</h2>
                <div class="space-y-3">
                    @forelse($order->histories as $hist)
                        @php
                            $actorLabel = 'Sistem';
                            if ($hist->actor) {
                                $roleLabel = $hist->actor->isAdmin() ? 'Admin' : 'Pelanggan';
                                $actorLabel = $hist->actor->name . ' (' . $roleLabel . ')';
                            }
                        @endphp
                        <div class="p-3.5 rounded-xl bg-zinc-50 border border-zinc-200 space-y-1.5">
                            <div class="flex items-center justify-between gap-2 text-xs">
                                <span class="font-semibold text-zinc-900">
                                    {{ \App\Models\Order::STATUS_LABELS[$hist->to_status] ?? $hist->to_status }}
                                </span>
                                <span class="text-zinc-500 shrink-0">
                                    {{ $hist->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                </span>
                            </div>
                            <div class="text-[11px] font-medium text-brand">
                                Pelaku: {{ $actorLabel }}
                            </div>
                            @if($hist->note)
                                <p class="text-xs text-zinc-600">{{ $hist->note }}</p>
                            @endif
                        </div>
                    @empty
                        <p class="text-xs text-zinc-500">Belum ada riwayat perubahan status.</p>
                    @endforelse
                </div>
                <a href="{{ route('chat.index') }}" class="block w-full text-center py-2.5 rounded-lg border border-zinc-300 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 transition">
                    Butuh Bantuan? Buka Live Chat Admin
                </a>
            </div>
        </div>
    </section>
@endsection