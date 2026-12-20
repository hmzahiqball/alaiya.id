@extends('layouts.app')

@section('title', 'Pesanan Saya — alaiya.id')

@section('content')
    <section class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="font-display font-bold text-3xl text-zinc-900">Pesanan Pre-Order Saya</h1>
                <p class="text-sm text-zinc-600 mt-1">Pantau tenggat pembayaran, status produksi, dan nomor resi pengiriman.</p>
            </div>
            <a href="{{ route('catalog.index') }}" class="px-4 py-2.5 rounded-lg bg-brand hover:bg-brand-dark text-white text-sm font-semibold transition">
                + Pesan Lagi
            </a>
        </div>

        <div class="space-y-4">
           @forelse($orders as $order)
                @php
                    $badgeClass = match ($order->status) {
                        \App\Models\Order::STATUS_COMPLETED => 'bg-emerald-100 text-emerald-800',
                        \App\Models\Order::STATUS_CANCELLED, \App\Models\Order::STATUS_EXPIRED => 'bg-rose-100 text-rose-800',
                        default => 'bg-brand-soft text-brand',
                    };
                @endphp
                <a href="{{ route('orders.show', $order) }}" class="block bg-white rounded-2xl border border-zinc-200 p-5 hover:shadow-md transition">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2.5">
                                <span class="font-display font-bold text-base text-zinc-900">{{ $order->order_number }}</span>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $badgeClass }}">
                                    {{ $order->statusLabel() }}
                                </span>
                                @if($order->canConfirmReceipt())
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        Konfirmasi Penerimaan Tersedia
                                    </span>
                                @endif
                            </div>
                            <div class="text-xs text-zinc-600">
                                {{ $order->batch->title }} • {{ $order->items->pluck('variant_name_snapshot')->join(', ') }} ({{ $order->totalQuantity() }} pcs)
                            </div>
                            @if($order->isWaitingPayment())
                                <div class="text-xs text-amber-700 font-medium">
                                    Batas bayar: {{ $order->payment_deadline->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                </div>
                            @elseif($order->tracking_number)
                                <div class="text-xs text-zinc-600">
                                    Kurir: {{ $order->courier }} • Resi: <span class="font-semibold text-zinc-900">{{ $order->tracking_number }}</span>
                                </div>
                            @elseif($order->isTerminated() && $order->cancellation_reason)
                                <div class="text-xs text-rose-700">
                                    Alasan: {{ $order->cancellation_reason }}
                                </div>
                            @endif
                        </div>
                        <div class="text-left sm:text-right">
                            <div class="font-display font-bold text-lg text-zinc-900">Rp {{ number_format($order->total_amount, 0, ',', '.') }}</div>
                            <div class="text-xs font-semibold text-brand mt-1">Lihat Detail & Tracking →</div>
                        </div>
                    </div>
                </a>
            @empty
                <div class="bg-white rounded-2xl border border-zinc-200 p-10 text-center text-sm text-zinc-500">
                    Anda belum memiliki pesanan PO.
                </div>
            @endforelse
        </div>
    </section>
@endsection
