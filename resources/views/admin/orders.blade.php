@extends('layouts.admin')

@section('title', 'Antrean PO, Produksi & Pengiriman — Admin alaiya.id')

@section('content')
    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="font-display font-bold text-2xl sm:text-3xl text-zinc-900">Antrean PO, Gerbang Produksi & Pengiriman</h1>
                <p class="text-sm text-zinc-600 mt-1">Kelola produksi per batch, rekap unit produksi per varian, input kurir & resi, serta pembatalan pesanan pending (FR-07).</p>
            </div>
        </div>

        {{-- Filters --}}
        <form method="GET" action="{{ route('admin.orders.index') }}" class="bg-white rounded-xl border border-zinc-200 p-4 flex flex-wrap items-center gap-3">
            <select name="batch_id" class="px-3 py-2 rounded-lg border border-zinc-300 bg-zinc-50 text-sm">
                <option value="">Semua Batch PO</option>
                @foreach($batches as $b)
                    <option value="{{ $b->id }}" {{ $batchFilter === $b->id ? 'selected' : '' }}>
                        {{ $b->batch_code }} — {{ $b->product->name }} ({{ strtoupper($b->status) }})
                    </option>
                @endforeach
            </select>
            <select name="status" class="px-3 py-2 rounded-lg border border-zinc-300 bg-zinc-50 text-sm">
                <option value="">Semua Status</option>
                @foreach(\App\Models\Order::STATUS_LABELS as $k => $lbl)
                    <option value="{{ $k }}" {{ $statusFilter === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-2 rounded-lg bg-zinc-900 text-white text-sm font-semibold">Filter</button>
        </form>

        {{-- Gerbang Produksi Batch & Rekap Unit Produksi per Varian (BR-05, AC-15, AC-16) --}}
        @if($activeBatch && $batchStats)
            <div class="bg-white rounded-2xl border border-zinc-200 p-5 space-y-4">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-display font-bold text-base text-zinc-900">
                                Gerbang Produksi: {{ $activeBatch->batch_code }} ({{ $activeBatch->product->name }})
                            </h2>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $activeBatch->status === 'closed' ? 'bg-zinc-900 text-white' : 'bg-emerald-100 text-emerald-800' }}">
                                Batch {{ $activeBatch->status === 'closed' ? 'Ditutup' : ($activeBatch->status === 'scheduled' ? 'Terjadwal' : 'Terbuka') }}
                            </span>
                        </div>
                        <p class="text-xs text-zinc-600">
                            Menunggu Pembayaran: <strong>{{ $batchStats['pending_count'] }} pesanan</strong> •
                            Siap Diproduksi (Dibayar): <strong>{{ $batchStats['paid_ready_count'] }} pesanan</strong> •
                            Total Unit Produksi Valid: <strong>{{ $batchStats['total_production_units'] }} pcs</strong>
                        </p>
                    </div>

                    <form method="POST" action="{{ route('admin.batches.start-production', $activeBatch) }}" class="shrink-0">
                        @csrf
                        <button type="submit"
                                @disabled(!$batchStats['can_start_production'])
                                class="px-4 py-2.5 rounded-lg text-xs font-semibold transition {{ $batchStats['can_start_production'] ? 'bg-brand hover:bg-brand-dark text-white' : 'bg-zinc-200 text-zinc-500 cursor-not-allowed' }}">
                            Mulai Produksi Batch ({{ $batchStats['paid_ready_count'] }} Pesanan)
                        </button>
                    </form>
                </div>

                @if($activeBatch->status !== 'closed')
                    <div class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3.5 py-2">
                        Gerbang produksi terkunci: tutup batch terlebih dahulu di menu Master Produk & Batch sebelum memulai produksi.
                    </div>
                @elseif($batchStats['pending_count'] > 0)
                    <div class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3.5 py-2">
                        Gerbang produksi terkunci: masih terdapat {{ $batchStats['pending_count'] }} pesanan dengan pembayaran tertunda pada batch ini.
                    </div>
                @endif

                {{-- Rekap Produksi Hanya Unit Lunas per Varian (AC-15) --}}
                <div class="pt-3 border-t border-zinc-100">
                    <div class="text-xs font-semibold text-zinc-800 mb-2">Rekap Produksi per Varian (Hanya Pesanan Lunas):</div>
                    @if($productionRecap->isNotEmpty())
                        <div class="flex flex-wrap gap-2">
                            @foreach($productionRecap as $recap)
                                <span class="px-3 py-1.5 rounded-lg bg-zinc-50 border border-zinc-200 text-xs font-medium text-zinc-800">
                                    {{ $recap->variant_name_snapshot }}: <strong>{{ (int) $recap->total_qty }} pcs</strong>
                                </span>
                            @endforeach
                        </div>
                    @else
                        <p class="text-xs text-zinc-500">Belum ada unit pesanan berstatus Dibayar ke atas pada batch ini.</p>
                    @endif
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            {{-- Queue List --}}
            <div class="lg:col-span-7 bg-white rounded-2xl border border-zinc-200 p-5 space-y-3">
                <h2 class="font-display font-bold text-base text-zinc-900">Daftar Pesanan ({{ $orders->count() }})</h2>
                @forelse($orders as $o)
                    @php $isSelected = $selectedOrder && $selectedOrder->id === $o->id; @endphp
                    <a href="{{ route('admin.orders.index', ['order_id' => $o->id, 'status' => $statusFilter, 'batch_id' => $batchFilter]) }}"
                       class="block p-4 rounded-xl border transition {{ $isSelected ? 'border-brand bg-brand-soft/60' : 'border-zinc-200 bg-zinc-50 hover:bg-zinc-100' }}">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <div class="font-semibold text-sm text-zinc-900">{{ $o->order_number }} — {{ $o->user->name }}</div>
                                <div class="text-xs text-zinc-600 mt-0.5">
                                    {{ $o->batch->batch_code }} • {{ $o->totalQuantity() }} pcs • Rp {{ number_format($o->total_amount, 0, ',', '.') }}
                                </div>
                            </div>
                            <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $isSelected ? 'bg-brand text-white' : 'bg-white border border-zinc-200 text-zinc-800' }}">
                                {{ $o->statusLabel() }}
                            </span>
                        </div>
                    </a>
                @empty
                    <div class="text-sm text-zinc-500 py-8 text-center">Tidak ada pesanan yang sesuai filter.</div>
                @endforelse
            </div>

            {{-- Right Fulfillment & Action Panel --}}
            <div class="lg:col-span-5 bg-white rounded-2xl border border-zinc-200 p-6 space-y-5">
                @if($selectedOrder)
                    <div class="space-y-1">
                        <div class="flex items-center justify-between">
                            <h2 class="font-display font-bold text-lg text-zinc-900">{{ $selectedOrder->order_number }}</h2>
                            <span class="px-2.5 py-0.5 rounded-full bg-brand-soft text-brand text-xs font-semibold">{{ $selectedOrder->statusLabel() }}</span>
                        </div>
                        <p class="text-xs text-zinc-600">{{ $selectedOrder->recipient_name }} ({{ $selectedOrder->recipient_phone }})</p>
                        <p class="text-xs text-zinc-500">{{ $selectedOrder->shipping_address }}, {{ $selectedOrder->postal_code }}</p>
                        @if($selectedOrder->paid_at)
                            <p class="text-xs text-emerald-700 font-medium">
                                Terbayar: {{ $selectedOrder->paid_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                            </p>
                        @endif
                        @if($selectedOrder->tracking_number)
                            <p class="text-xs text-zinc-800 font-medium">
                                Pengiriman: {{ $selectedOrder->courier }} • Resi: <span class="text-brand font-bold">{{ $selectedOrder->tracking_number }}</span>
                                @if($selectedOrder->shipped_at)
                                    ({{ $selectedOrder->shipped_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB)
                                @endif
                            </p>
                        @endif
                    </div>

                    @if($selectedOrder->payments->contains(fn ($p) => $p->is_late_settlement))
                        <div class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900">
                            <strong>Perhatian (Late Settlement):</strong> Terdapat pembayaran Midtrans yang masuk setelah pesanan berakhir. Periksa untuk pengembalian dana manual.
                        </div>
                    @endif

                    <div class="rounded-xl bg-zinc-50 border border-zinc-200 p-3.5 text-xs space-y-1">
                        @foreach($selectedOrder->items as $it)
                            <div class="flex justify-between">
                                <span>{{ $it->product_name_snapshot }} ({{ $it->variant_name_snapshot }}) × {{ $it->quantity }}</span>
                                <span class="font-semibold">Rp {{ number_format($it->line_total, 0, ',', '.') }}</span>
                            </div>
                        @endforeach
                        <div class="flex justify-between text-zinc-500 pt-1 border-t border-zinc-200">
                            <span>Ongkir ({{ $selectedOrder->courier }})</span>
                            <span>Rp {{ number_format($selectedOrder->shipping_cost, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex justify-between font-bold text-zinc-900">
                            <span>Total Tagihan</span>
                            <span>Rp {{ number_format($selectedOrder->total_amount, 0, ',', '.') }}</span>
                        </div>
                    </div>

                    {{-- 1. Status Dibayar: arahkan ke Mulai Produksi Batch --}}
                    @if($selectedOrder->status === \App\Models\Order::STATUS_PAID)
                        <div class="rounded-xl bg-zinc-50 border border-zinc-200 p-3.5 text-xs text-zinc-700 space-y-2">
                            <div class="font-semibold text-zinc-900">Siap Masuk Tahap Produksi</div>
                            <p>Pemindahan ke status <strong>Diproduksi</strong> dijalankan sekaligus per batch melalui panel <strong>Gerbang Produksi</strong> di atas setelah batch ditutup dan tidak ada pembayaran tertunda.</p>
                        </div>
                    @endif

                    {{-- 2. Status Diproduksi -> Dikirim (Wajib Kurir & Resi — AC-15, AC-16) --}}
                    @if($selectedOrder->status === \App\Models\Order::STATUS_IN_PRODUCTION)
                        <form method="POST" action="{{ route('admin.orders.advance', $selectedOrder) }}" class="space-y-2.5 pt-2 border-t border-zinc-200">
                            @csrf
                            <input type="hidden" name="target_status" value="{{ \App\Models\Order::STATUS_SHIPPED }}">
                            <div class="text-xs font-semibold text-zinc-800">Input Pengiriman & Nomor Resi</div>
                            <input name="courier" type="text" value="{{ $selectedOrder->courier }}" required placeholder="Nama Kurir (mis. JNE Reguler)"
                                   class="w-full px-3 py-2 rounded-lg border border-zinc-300 bg-zinc-50 text-xs">
                            <input name="tracking_number" type="text" required placeholder="Nomor Resi Pengiriman"
                                   class="w-full px-3 py-2 rounded-lg border border-zinc-300 bg-zinc-50 text-xs">
                            <button type="submit" class="w-full py-2.5 rounded-lg bg-zinc-900 hover:bg-zinc-800 text-white text-xs font-semibold transition">
                                Tandai sebagai Dikirim
                            </button>
                        </form>
                    @endif

                    {{-- 3. Status Dikirim -> Selesai Cadangan Admin >= 7 Hari + Wajib Catatan (AC-25, AC-26) --}}
                    @if($selectedOrder->status === \App\Models\Order::STATUS_SHIPPED)
                        @if($selectedOrder->canAdminCompleteFallback())
                            <form method="POST" action="{{ route('admin.orders.advance', $selectedOrder) }}" class="space-y-2.5 pt-2 border-t border-zinc-200">
                                @csrf
                                <input type="hidden" name="target_status" value="{{ \App\Models\Order::STATUS_COMPLETED }}">
                                <div class="text-xs font-semibold text-zinc-800">Selesaikan Pesanan (Cadangan Admin ≥ 7 Hari)</div>
                                <input name="note" type="text" required placeholder="Catatan wajib (mis. Konfirmasi penerimaan via WhatsApp)..."
                                       class="w-full px-3 py-2 rounded-lg border border-zinc-300 bg-zinc-50 text-xs">
                                <button type="submit" class="w-full py-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition">
                                    Tandai sebagai Selesai
                                </button>
                            </form>
                        @else
                            <div class="rounded-xl bg-zinc-50 border border-zinc-200 p-3.5 text-xs text-zinc-600">
                                Menunggu pelanggan menekan <strong>Pesanan Diterima</strong>. Tombol penyelesaian cadangan oleh Admin baru aktif apabila belum dikonfirmasi selama <strong>≥ 7 hari</strong> sejak waktu kirim.
                            </div>
                        @endif
                    @endif

                    {{-- 4. Pembatalan Pesanan Menunggu Pembayaran (Wajib Alasan + Cancel API Midtrans — BR-09, AC-17, AC-27, AC-28) --}}
                    @if($selectedOrder->status === \App\Models\Order::STATUS_WAITING_PAYMENT)
                        <form method="POST" action="{{ route('admin.orders.cancel', $selectedOrder) }}" class="space-y-2 pt-2 border-t border-zinc-200">
                            @csrf
                            <div class="text-xs font-semibold text-rose-800">Batalkan Pesanan Pending</div>
                            <input name="reason" type="text" required placeholder="Alasan pembatalan wajib diisi..."
                                   class="w-full px-3 py-2 rounded-lg border border-zinc-300 bg-zinc-50 text-xs">
                            <button type="submit" class="w-full py-2 rounded-lg border border-rose-300 bg-rose-50 text-rose-800 text-xs font-semibold hover:bg-rose-100 transition">
                                Batalkan Pesanan & Lepas Kuota
                            </button>
                        </form>
                    @endif

                    {{-- Riwayat Status Pesanan --}}
                    <div class="pt-3 border-t border-zinc-200 space-y-2">
                        <div class="text-xs font-semibold text-zinc-800">Riwayat Perubahan Status</div>
                        @foreach($selectedOrder->histories as $hist)
                            @php
                                $actor = $hist->actor
                                    ? $hist->actor->name . ' (' . ($hist->actor->isAdmin() ? 'Admin' : 'Pelanggan') . ')'
                                    : 'Sistem';
                            @endphp
                            <div class="p-2.5 rounded-lg bg-zinc-50 border border-zinc-200 text-xs space-y-0.5">
                                <div class="flex justify-between gap-2">
                                    <span class="font-semibold text-zinc-900">{{ \App\Models\Order::STATUS_LABELS[$hist->to_status] ?? $hist->to_status }}</span>
                                    <span class="text-zinc-500">{{ $hist->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</span>
                                </div>
                                <div class="text-[11px] text-brand font-medium">Pelaku: {{ $actor }}</div>
                                @if($hist->note)
                                    <p class="text-zinc-600">{{ $hist->note }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-sm text-zinc-500 text-center py-8">Pilih pesanan di sebelah kiri untuk memeriksa detail.</div>
                @endif
            </div>
        </div>
    </div>
@endsection