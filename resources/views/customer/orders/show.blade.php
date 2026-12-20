@extends('layouts.app')

@section('title', 'Detail & Pembayaran ' . $order->order_number . ' — alaiya.id')

@section('content')
    @php
        $steps = \App\Models\Order::TRACKING_STEPS;
        $keys = array_keys($steps);
        $currentIdx = array_search($order->status, $keys, true);
        $canPay = $order->canPayWithMidtrans();
        $hasFailedAttempt = $order->hasFailedMidtransAttempt();
        $latestMidtrans = $order->latestMidtransPayment();
        $midtransConfigured = filled(config('midtrans.client_key')) && filled(config('midtrans.server_key'));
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
            <span class="px-4 py-1.5 rounded-full text-sm font-semibold self-start sm:self-auto {{ in_array($order->status, ['dibatalkan', 'kedaluwarsa'], true) ? 'bg-rose-100 text-rose-800' : 'bg-brand text-white' }}">
                {{ $order->statusLabel() }}
            </span>
        </div>

        {{-- 5-Step Progress Bar (Mode Midtrans Demo — BR-04 & BR-05) --}}
        <div class="bg-white rounded-2xl border border-zinc-200 p-5 overflow-x-auto">
            <div class="flex items-center justify-between gap-2 min-w-[580px]">
                @foreach($steps as $label)
                    @php
                        $active = !$order->isTerminated() && $currentIdx !== false && $loop->index <= $currentIdx;
                    @endphp
                    <span class="px-3 py-1.5 rounded-full text-xs font-semibold {{ $active ? 'bg-brand text-white' : 'bg-zinc-100 text-zinc-500' }}">
                        {{ $label }}
                    </span>
                @endforeach
            </div>
        </div>

        {{-- Tombol Konfirmasi Pesanan Diterima (HANYA tampil saat status = dikirim, AC-13 & AC-24) --}}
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
                {{-- Kotak Pembayaran Midtrans Sandbox (FR-05A) --}}
                <div class="bg-white rounded-2xl border border-zinc-200 p-6 space-y-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 pb-3">
                        <div>
                            <h2 class="font-display font-bold text-lg text-zinc-900">Pembayaran via Midtrans Demo (Sandbox)</h2>
                            <p class="text-xs text-zinc-500">Virtual Account (BCA/BNI/BRI/Mandiri), QRIS, GoPay &amp; E-Wallet Sandbox</p>
                        </div>
                        <span class="px-2.5 py-1 rounded-md bg-brand-soft text-brand text-xs font-semibold">
                            {{ config('midtrans.is_production') ? 'Production' : 'Sandbox Mode' }}
                        </span>
                    </div>

                    {{-- Ringkasan Tagihan Snapshot (BR-06) --}}
                    <div class="rounded-xl bg-zinc-50 border border-zinc-200 p-4 text-sm space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-zinc-500">Subtotal Produk ({{ $order->totalQuantity() }} pcs)</span>
                            <span class="font-medium text-zinc-900 tabular-nums">Rp {{ number_format($order->subtotal, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-zinc-500">Ongkos Kirim ({{ $order->courier }})</span>
                            <span class="font-medium text-zinc-900 tabular-nums">Rp {{ number_format($order->shipping_cost, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex items-center justify-between pt-2 border-t border-zinc-200">
                            <span class="font-semibold text-zinc-900">Total Tagihan (Gross Amount)</span>
                            <span class="font-display font-bold text-lg text-brand tabular-nums">Rp {{ number_format($order->total_amount, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex items-center justify-between text-xs pt-1">
                            <span class="text-zinc-500">Tenggat Pembayaran (24 Jam)</span>
                            <span class="font-semibold {{ now()->gt($order->payment_deadline) && $order->status === 'menunggu_pembayaran' ? 'text-rose-700' : 'text-amber-700' }}">
                                {{ $order->payment_deadline->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                            </span>
                        </div>
                        @if($order->paid_at)
                            <div class="flex items-center justify-between text-xs">
                                <span class="text-zinc-500">Waktu Terbayar</span>
                                <span class="font-semibold text-emerald-700">
                                    {{ $order->paid_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                </span>
                            </div>
                        @endif
                    </div>

                    {{-- Inline Feedback Box untuk JS Snap --}}
                    <div id="midtrans-feedback" class="hidden rounded-xl border px-4 py-3 text-xs font-medium"></div>

                    {{-- Area Aksi Pembayaran berdasarkan Status --}}
                    @if($canPay)
                        @if(!$midtransConfigured)
                            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900 space-y-1">
                                <div class="font-semibold">Kunci Midtrans Sandbox Belum Diatur di .env</div>
                                <p>Isi <code>MIDTRANS_CLIENT_KEY</code> dan <code>MIDTRANS_SERVER_KEY</code> pada file <code>.env</code> dari Dashboard Midtrans Sandbox agar pop-up Snap dapat dibuka.</p>
                            </div>
                        @endif

                        @if($hasFailedAttempt)
                            <div class="rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900">
                                Percobaan pembayaran sebelumnya ditolak atau dibatalkan. Reservasi kuota PO Anda tetap aman selama sebelum tenggat 24 jam — silakan klik <strong>Bayar Ulang</strong>.
                            </div>
                        @endif

                        <div class="flex flex-col sm:flex-row gap-3">
                            <button type="button"
                                    id="btn-midtrans-pay"
                                    data-pay-url="{{ route('orders.pay', $order) }}"
                                    data-sync-url="{{ route('orders.sync-payment', $order) }}"
                                    data-status-url="{{ route('orders.status', $order) }}"
                                    class="flex-1 px-5 py-3 rounded-lg bg-brand hover:bg-brand-dark disabled:opacity-60 disabled:cursor-not-allowed text-white text-sm font-semibold transition">
                                {{ $hasFailedAttempt ? 'Bayar Ulang via Midtrans Demo' : 'Bayar Sekarang (Midtrans Demo)' }}
                            </button>

                            <form method="POST" action="{{ route('orders.sync-payment', $order) }}" class="sm:w-auto">
                                @csrf
                                <button type="submit"
                                        id="btn-midtrans-sync"
                                        class="w-full px-4 py-3 rounded-lg border border-zinc-300 bg-white hover:bg-zinc-50 text-zinc-800 text-sm font-semibold transition">
                                    Cek Status Pembayaran
                                </button>
                            </form>
                        </div>

                        <div class="rounded-xl bg-zinc-50 border border-zinc-200/80 p-3.5 text-xs text-zinc-600 space-y-1">
                            <div class="font-semibold text-zinc-800">Panduan Simulasi Pembayaran Demo:</div>
                            <p>
                                1. Klik <strong>Bayar Sekarang</strong> lalu pilih kanal Virtual Account (BCA/BNI/BRI) atau QRIS.<br>
                                2. Salin nomor VA / kode bayar dan selesaikan simulasi melalui
                                <a href="{{ config('midtrans.simulator_url') }}" target="_blank" rel="noopener noreferrer" class="text-brand font-semibold underline">
                                    Midtrans Sandbox Payment Simulator
                                </a>.<br>
                                3. Jika status belum otomatis berubah di demo lokal, klik tombol <strong>Cek Status Pembayaran</strong>.
                            </p>
                        </div>
                    @elseif($order->status === \App\Models\Order::STATUS_WAITING_PAYMENT && now()->gt($order->payment_deadline))
                        <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-900 space-y-2">
                            <div class="font-semibold">Tenggat Pembayaran 24 Jam Telah Berakhir</div>
                            <p>Pembuatan sesi pembayaran Midtrans baru dinonaktifkan. Jika Anda sudah sempat membayar sebelum tenggat, klik tombol di bawah untuk sinkronisasi terakhir.</p>
                            @if($latestMidtrans)
                                <form method="POST" action="{{ route('orders.sync-payment', $order) }}">
                                    @csrf
                                    <button type="submit" class="px-3.5 py-2 rounded-lg border border-rose-300 bg-white text-rose-800 text-xs font-semibold hover:bg-rose-100">
                                        Cek Status Pembayaran
                                    </button>
                                </form>
                            @endif
                        </div>
                    @elseif(in_array($order->status, ['dibayar', 'diproduksi', 'dikirim', 'selesai'], true))
                        <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-xs text-emerald-900 space-y-1">
                            <div class="font-semibold">Pembayaran Lunas &amp; Terverifikasi</div>
                            <p>
                                Metode: <strong>{{ $latestMidtrans ? $latestMidtrans->paymentTypeLabel() : 'Terverifikasi' }}</strong>
                                @if($latestMidtrans?->midtrans_order_id)
                                    • ID Transaksi: <code class="font-mono">{{ $latestMidtrans->midtrans_order_id }}</code>
                                @endif
                            </p>
                        </div>
                    @elseif(in_array($order->status, ['dibatalkan', 'kedaluwarsa'], true))
                        <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-900 space-y-1">
                            <div class="font-semibold">Pesanan {{ $order->statusLabel() }}</div>
                            @if($order->cancellation_reason)
                                <p>Keterangan: {{ $order->cancellation_reason }}</p>
                            @endif
                        </div>
                    @endif

                    {{-- Riwayat Percobaan Pembayaran --}}
                    @if($order->payments->isNotEmpty())
                        <div class="pt-4 border-t border-zinc-200 space-y-2.5">
                            <div class="text-xs font-semibold text-zinc-800">Riwayat Transaksi Pembayaran</div>
                            @foreach($order->payments as $pay)
                                @php
                                    $badgeClass = match (true) {
                                        $pay->isMidtransPaid() || $pay->status === 'approved' => 'bg-emerald-100 text-emerald-800',
                                        $pay->isMidtransFailed() || $pay->status === 'rejected' => 'bg-rose-100 text-rose-800',
                                        default => 'bg-amber-100 text-amber-800',
                                    };
                                @endphp
                                <div class="text-xs p-3 rounded-lg bg-zinc-50 border border-zinc-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                    <div class="space-y-0.5">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $badgeClass }}">
                                                {{ $pay->statusBadgeLabel() }}
                                            </span>
                                            @if($pay->midtrans_order_id)
                                                <span class="font-mono text-[11px] text-zinc-600">{{ $pay->midtrans_order_id }}</span>
                                            @endif
                                            <span class="font-semibold text-zinc-900 tabular-nums">Rp {{ number_format($pay->amount, 0, ',', '.') }}</span>
                                        </div>
                                        <div class="text-zinc-500">
                                            Kanal: {{ $pay->paymentTypeLabel() }}
                                            @if($pay->paid_at)
                                                • Dibayar {{ $pay->paid_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                            @endif
                                        </div>
                                        @if($pay->rejection_reason)
                                            <div class="text-rose-700">Catatan: {{ $pay->rejection_reason }}</div>
                                        @endif
                                        @if($pay->is_late_settlement)
                                            <div class="text-amber-800 font-semibold">Ditandai Late Settlement — menunggu tindak lanjut Admin.</div>
                                        @endif
                                    </div>
                                    <span class="text-zinc-400 flex-shrink-0">
                                        {{ $pay->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- Rincian Produk PO --}}
                <div class="bg-white rounded-2xl border border-zinc-200 p-6 space-y-3">
                    <h2 class="font-display font-bold text-lg text-zinc-900">Rincian Item Pre-Order</h2>
                    <div class="divide-y divide-zinc-100 text-sm">
                        @foreach($order->items as $item)
                            <div class="py-2.5 flex items-center justify-between gap-4">
                                <div>
                                    <div class="font-semibold text-zinc-900">{{ $item->product_name_snapshot }}</div>
                                    <div class="text-xs text-zinc-500">
                                        Warna: {{ $item->variant_name_snapshot }} • {{ $item->quantity }} pcs × Rp {{ number_format($item->unit_price, 0, ',', '.') }}
                                    </div>
                                </div>
                                <div class="font-semibold text-zinc-900 tabular-nums">
                                    Rp {{ number_format($item->line_total, 0, ',', '.') }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Shipping & Tracking Info --}}
                <div class="bg-white rounded-2xl border border-zinc-200 p-6 space-y-2 text-sm">
                    <h2 class="font-display font-bold text-lg text-zinc-900">Informasi Pengiriman &amp; Resi</h2>
                    <p class="text-zinc-600">{{ $order->recipient_name }} ({{ $order->recipient_phone }}) — {{ $order->shipping_address }}, {{ $order->postal_code }}</p>
                    <p class="font-medium text-zinc-900">
                        Kurir: {{ $order->courier }} • No. Resi:
                        <span class="text-brand font-bold">{{ $order->tracking_number ?: 'Menunggu pengiriman oleh Admin' }}</span>
                    </p>
                </div>
            </div>

                       {{-- Audit Trail --}}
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
                                <span class="font-semibold text-zinc-900">{{ \App\Models\Order::STATUS_LABELS[$hist->to_status] ?? $hist->to_status }}</span>
                                <span class="text-zinc-500 shrink-0">{{ $hist->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</span>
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

    @if($canPay)
        @if(filled(config('midtrans.client_key')))
            <script src="{{ config('midtrans.snap_js_url') }}" data-client-key="{{ config('midtrans.client_key') }}"></script>
        @endif

        <script>
            (function () {
                const payBtn = document.getElementById('btn-midtrans-pay');
                const feedbackBox = document.getElementById('midtrans-feedback');
                const csrfToken = @json(csrf_token());

                if (!payBtn) return;

                function showFeedback(type, message) {
                    if (!feedbackBox) return;
                    const styles = {
                        info: 'border-sky-200 bg-sky-50 text-sky-900',
                        success: 'border-emerald-200 bg-emerald-50 text-emerald-900',
                        error: 'border-rose-200 bg-rose-50 text-rose-900',
                    };
                    feedbackBox.className = 'rounded-xl border px-4 py-3 text-xs font-medium ' + (styles[type] || styles.info);
                    feedbackBox.textContent = message;
                    feedbackBox.classList.remove('hidden');
                }

                async function syncPaymentStatus(syncUrl) {
                    showFeedback('info', 'Menyinkronkan status pembayaran dengan Midtrans Sandbox...');
                    try {
                        const res = await fetch(syncUrl, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': csrfToken,
                                'Accept': 'application/json',
                            },
                        });
                        const data = await res.json();
                        showFeedback(data.paid ? 'success' : 'info', data.message || 'Status pembayaran diperbarui.');
                        setTimeout(() => window.location.reload(), 900);
                    } catch (err) {
                        showFeedback('info', 'Silakan tekan tombol "Cek Status Pembayaran" untuk memperbarui status pesanan.');
                    }
                }

                payBtn.addEventListener('click', async () => {
                    const originalText = payBtn.textContent.trim();
                    payBtn.disabled = true;
                    payBtn.textContent = 'Menyiapkan Midtrans Snap...';
                    showFeedback('info', 'Menghubungkan ke Midtrans Sandbox...');

                    const payUrl = payBtn.dataset.payUrl;
                    const syncUrl = payBtn.dataset.syncUrl;

                    try {
                        const response = await fetch(payUrl, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': csrfToken,
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                            },
                            body: JSON.stringify({}),
                        });

                        const data = await response.json();
                        if (!response.ok || !data.snap_token) {
                            throw new Error(data.message || 'Gagal mendapatkan Snap Token Midtrans.');
                        }

                        if (window.snap && typeof window.snap.pay === 'function') {
                            showFeedback('info', `Sesi pembayaran ${data.midtrans_order_id} siap. Selesaikan pembayaran pada jendela Midtrans.`);
                            window.snap.pay(data.snap_token, {
                                onSuccess: function () {
                                    syncPaymentStatus(syncUrl);
                                },
                                onPending: function () {
                                    showFeedback('info', 'Instruksi pembayaran telah dibuat. Selesaikan pembayaran di Midtrans Simulator lalu klik "Cek Status Pembayaran".');
                                    setTimeout(() => window.location.reload(), 1200);
                                },
                                onError: function () {
                                    syncPaymentStatus(syncUrl);
                                },
                                onClose: function () {
                                    showFeedback('info', 'Jendela pembayaran ditutup. Anda dapat melanjutkan dengan tombol Bayar Sekarang atau Cek Status Pembayaran.');
                                    payBtn.disabled = false;
                                    payBtn.textContent = originalText;
                                },
                            });
                        } else if (data.redirect_url) {
                            window.location.href = data.redirect_url;
                        } else {
                            throw new Error('Skrip Snap.js Midtrans gagal dimuat. Periksa koneksi internet atau MIDTRANS_CLIENT_KEY.');
                        }
                    } catch (err) {
                        showFeedback('error', err.message || 'Terjadi kendala saat membuka pembayaran Midtrans.');
                        payBtn.disabled = false;
                        payBtn.textContent = originalText;
                    }
                });

                // Auto-polling lokal ringan tiap 3 detik (0 request ke Midtrans) agar halaman otomatis refresh begitu Webhook masuk
                const statusUrl = payBtn.dataset.statusUrl;
                if (statusUrl) {
                    const pollTimer = setInterval(async () => {
                        if (document.hidden) return;
                        try {
                            const res = await fetch(statusUrl, {
                                headers: { 'Accept': 'application/json' },
                            });
                            if (!res.ok) return;
                            const data = await res.json();
                            if (data.order_status && data.order_status !== 'menunggu_pembayaran') {
                                clearInterval(pollTimer);
                                showFeedback(
                                    data.paid ? 'success' : 'info',
                                    data.paid
                                        ? 'Pembayaran diterima via Webhook Midtrans! Memperbarui halaman...'
                                        : `Status pesanan diperbarui menjadi ${data.order_status_label}. Memperbarui halaman...`
                                );
                                setTimeout(() => window.location.reload(), 600);
                            }
                        } catch (e) {
                            // abaikan error jaringan sementara saat polling
                        }
                    }, 3000);
                }
            })();
        </script>
    @endif
@endsection
