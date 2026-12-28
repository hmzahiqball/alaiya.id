@extends('layouts.admin')

@section('title', 'Master Produk & Batch PO — Admin alaiya.id')

@section('content')
    @php
        $editItem = $editingProduct ?? null;
        $editBatch = $editingBatch ?? null;
    @endphp

    <div class="space-y-8">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h1 class="font-display font-bold text-2xl sm:text-3xl text-slate-900">Master Item Produk & Batch PO</h1>
                <p class="text-sm text-slate-600 mt-1">Kelola data produk fashion harian non-batik, dimensi detail, varian warna, serta kuota batch PO (FR-03).</p>
            </div>
            @if($editItem || $editBatch)
                <a href="{{ route('admin.products.index') }}" class="inline-flex items-center self-start px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition">
                    + Kembali ke Mode Tambah Baru
                </a>
            @endif
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6 items-start">
            {{-- 1. Form Master Item (Produk & Varian — T-05) --}}
            <form method="POST"
                  action="{{ $editItem ? route('admin.products.update', $editItem) : route('admin.products.store') }}"
                  enctype="multipart/form-data"
                  class="bg-white rounded-2xl border {{ $editItem ? 'border-brand ring-2 ring-brand/15' : 'border-slate-200' }} shadow-sm p-6 space-y-4">
                @csrf
                @if($editItem)
                    @method('PUT')
                @endif

                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-display font-bold text-lg text-slate-900">
                        {{ $editItem ? '1. Edit Master Item: ' . $editItem->name : '1. Form Master Item (Produk & Varian)' }}
                    </h2>
                    @if($editItem)
                        <a href="{{ route('admin.products.index') }}" class="text-xs font-semibold text-rose-600 hover:underline">Batal Edit</a>
                    @endif
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Produk (Non-Batik)</label>
                        <input name="name" type="text" required
                               value="{{ old('name', $editItem?->name) }}"
                               placeholder="Contoh: Alaiya Daily Voal Scarf"
                               class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Kategori (Non-Batik)</label>
                        <input name="category" type="text" list="non-batik-categories" required
                               value="{{ old('category', $editItem?->category ?? 'Scarf Harian') }}"
                               placeholder="Pilih / ketik kategori"
                               class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                        <datalist id="non-batik-categories">
                            <option value="Scarf Harian"></option>
                            <option value="Pashmina"></option>
                            <option value="Daily Wear"></option>
                            <option value="Blouse & Tunik"></option>
                            <option value="Aksesoris Hijab"></option>
                        </datalist>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Harga Satuan (Rp)</label>
                        <input name="price" type="number" min="1000" required
                               value="{{ old('price', $editItem?->price ?? 49000) }}"
                               class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Bahan</label>
                        <input name="material" type="text" required
                               value="{{ old('material', $editItem?->material) }}"
                               placeholder="Voal Ultrafine Premium"
                               class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Dimensi / Panduan Ukuran (Dipublikasikan Detail)</label>
                    <input name="dimensions" type="text" required
                           value="{{ old('dimensions', $editItem?->dimensions) }}"
                           placeholder="115 cm × 115 cm (All Size / Standar Harian)"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                </div>

                @if(!$editItem)
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Varian Warna Awal (pisahkan dengan koma)</label>
                        <input name="colors" type="text" required
                               value="{{ old('colors', 'Sage Green, Dusty Rose, Navy') }}"
                               placeholder="Sage Green, Dusty Rose, Cream Oat, Navy"
                               class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                    </div>
                @else
                    <div class="rounded-lg bg-brand-soft px-3 py-2 text-xs text-brand">
                        Pengelolaan varian warna produk ini dapat dilakukan langsung pada kartu produk di daftar bawah.
                    </div>
                @endif

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Upload Foto Produk (Opsional)</label>
                        <input name="image_file" type="file" accept="image/*"
                               class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-brand-soft file:text-brand hover:file:bg-slate-200">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Atau URL Gambar (Opsional)</label>
                        <input name="image_url" type="text"
                               value="{{ old('image_url', $editItem?->image_url) }}"
                               placeholder="https://..."
                               class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Deskripsi Produk</label>
                    <textarea name="description" rows="2" placeholder="Penjelasan singkat karakteristik bahan dan kenyamanan pemakaian harian..."
                              class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">{{ old('description', $editItem?->description) }}</textarea>
                </div>

                <div class="flex flex-wrap items-center gap-3 pt-1">
                    <button type="submit" name="publish_action" value="draft"
                            class="px-4 py-2.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-sm font-semibold transition">
                        Simpan Draf
                    </button>
                    <button type="submit" name="publish_action" value="publish"
                            class="px-5 py-2.5 rounded-lg bg-brand hover:bg-brand-dark text-white text-sm font-semibold transition shadow-sm">
                        {{ $editItem ? 'Simpan & Terbitkan' : 'Terbitkan ke Katalog' }}
                    </button>
                </div>
            </form>

            {{-- 2. Kartu Pengaturan Batch PO (Mode Buka Baru & Mode Edit Batch — T-06 / Figma Tampilan 10) --}}
            <div class="bg-white rounded-2xl border {{ $editBatch ? 'border-brand ring-2 ring-brand/15' : 'border-slate-200' }} shadow-sm p-6 space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-display font-bold text-lg text-slate-900">
                        {{ $editBatch ? '2. Pengaturan ' . $editBatch->batch_code : '2. Buka / Jadwalkan Batch PO Baru' }}
                    </h2>
                    @if($editBatch)
                        <div class="flex items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $editBatch->status === 'open' ? 'bg-emerald-100 text-emerald-800' : ($editBatch->status === 'scheduled' ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-700') }}">
                                {{ $editBatch->status === 'open' ? 'Terbuka' : ($editBatch->status === 'scheduled' ? 'Terjadwal' : 'Ditutup') }}
                            </span>
                            <a href="{{ route('admin.products.index') }}" class="text-xs font-semibold text-rose-600 hover:underline">Batal</a>
                        </div>
                    @endif
                </div>

                <form id="batch-main-form"
                      method="POST"
                      action="{{ $editBatch ? route('admin.batches.update', $editBatch) : route('admin.batches.store') }}"
                      class="space-y-4">
                    @csrf
                    @if($editBatch)
                        @method('PATCH')
                    @endif

                    @if(!$editBatch)
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Pilih Produk (Maks. 1 Batch Terbuka / Produk)</label>
                            <select name="product_id" required class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                                @foreach($products as $p)
                                    <option value="{{ $p->id }}" {{ (int) old('product_id') === $p->id ? 'selected' : '' }}>
                                        {{ $p->name }} (Rp {{ number_format($p->price, 0, ',', '.') }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Kode Batch Unik</label>
                                <input name="batch_code" type="text" required value="{{ old('batch_code') }}" placeholder="PO-13-VOAL"
                                       class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm uppercase focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Judul Batch</label>
                                <input name="title" type="text" required value="{{ old('title') }}" placeholder="Batch PO #13 — Daily Voal"
                                       class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                            </div>
                        </div>
                    @else
                        <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 text-xs space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="font-semibold text-slate-800">Produk: {{ $editBatch->product?->name }}</span>
                                <span class="text-slate-500">Kode: {{ $editBatch->batch_code }}</span>
                            </div>
                            @php
                                $pctEdit = $editBatch->quota_total > 0 ? min(100, round(($editBatch->allocated_units / $editBatch->quota_total) * 100)) : 0;
                            @endphp
                            <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden">
                                <div class="h-full bg-brand rounded-full" style="width: {{ $pctEdit }}%"></div>
                            </div>
                            <div class="font-medium text-brand">
                                Teralokasi: {{ $editBatch->allocated_units }} / {{ $editBatch->quota_total }} pcs (Sisa {{ $editBatch->remainingQuota() }} pcs) • BR-03
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Judul Batch</label>
                            <input name="title" type="text" required value="{{ old('title', $editBatch->title) }}"
                                   class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                        </div>
                    @endif

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Periode Mulai</label>
                            <input name="start_at" type="datetime-local" required
                                   value="{{ old('start_at', ($editBatch ? $editBatch->start_at : now())->format('Y-m-d\TH:i')) }}"
                                   class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Periode Selesai</label>
                            <input name="end_at" type="datetime-local" required
                                   value="{{ old('end_at', ($editBatch ? $editBatch->end_at : now()->addDays(14))->format('Y-m-d\TH:i')) }}"
                                   class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Kuota Total (pcs)</label>
                            <input name="quota_total" type="number"
                                   min="{{ $editBatch ? max(1, $editBatch->allocated_units) : 1 }}"
                                   required
                                   value="{{ old('quota_total', $editBatch?->quota_total ?? 100) }}"
                                   class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Status Batch</label>
                            <select name="status" class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                                <option value="open" {{ old('status', $editBatch?->status ?? 'open') === 'open' ? 'selected' : '' }}>Terbuka</option>
                                <option value="scheduled" {{ old('status', $editBatch?->status) === 'scheduled' ? 'selected' : '' }}>Terjadwal</option>
                                @if($editBatch)
                                    <option value="closed" {{ old('status', $editBatch->status) === 'closed' ? 'selected' : '' }}>Ditutup</option>
                                @endif
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Estimasi Produksi</label>
                            <input name="production_estimate" type="text" required
                                   value="{{ old('production_estimate', $editBatch?->production_estimate ?? '7-10 hari kerja') }}"
                                   class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <button type="submit" class="px-5 py-2.5 rounded-lg bg-brand hover:bg-brand-dark text-white text-sm font-semibold transition shadow-sm">
                            {{ $editBatch ? 'Simpan Batch' : 'Buka / Simpan Batch PO' }}
                        </button>

                        @if($editBatch && $editBatch->status !== 'closed')
                            <button type="submit"
                                    form="close-selected-batch-form"
                                    class="px-4 py-2.5 rounded-lg border border-rose-300 bg-white hover:bg-rose-50 text-rose-700 text-sm font-semibold transition">
                                Tutup Batch PO
                            </button>
                        @endif
                    </div>
                </form>

                @if($editBatch && $editBatch->status !== 'closed')
                    <form id="close-selected-batch-form" method="POST" action="{{ route('admin.batches.close', $editBatch) }}" class="hidden">
                        @csrf
                        @method('PATCH')
                    </form>
                @endif
            </div>
        </div>

        {{-- Daftar Produk, Varian Warna & Batch PO --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-5">
            <h2 class="font-display font-bold text-lg text-slate-900">Daftar Master Produk, Varian Warna & Batch PO</h2>

            <div class="space-y-4">
                @foreach($products as $product)
                    <div class="rounded-xl border border-slate-200 p-4 sm:p-5 space-y-4">
                        {{-- Baris Info Produk & Aksi Edit / Toggle --}}
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div class="flex items-start gap-3.5">
                                @if($product->image_url)
                                    <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="w-14 h-14 rounded-xl object-cover border border-slate-200 flex-shrink-0 bg-slate-100">
                                @endif
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-semibold text-base text-slate-900">{{ $product->name }}</span>
                                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $product->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">
                                            {{ $product->is_active ? 'Aktif di Katalog' : 'Draf / Nonaktif' }}
                                        </span>
                                        <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-brand-soft text-brand">
                                            {{ $product->category }}
                                        </span>
                                    </div>
                                    <div class="text-xs text-slate-600 mt-1">
                                        <span class="font-semibold text-slate-900">Rp {{ number_format($product->price, 0, ',', '.') }}</span> • {{ $product->material }} • {{ $product->dimensions }}
                                    </div>
                                </div>
                            </div>

                            <div class="flex items-center gap-2 self-start sm:self-center">
                                <a href="{{ route('admin.products.index', ['edit' => $product->id]) }}"
                                   class="px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-brand transition">
                                    Edit Produk
                                </a>
                                <form method="POST" action="{{ route('admin.products.toggle', $product) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="px-3.5 py-2 rounded-lg border {{ $product->is_active ? 'border-slate-300 text-slate-700 hover:bg-slate-50' : 'border-brand bg-brand text-white hover:bg-brand-dark' }} text-xs font-semibold transition">
                                        {{ $product->is_active ? 'Nonaktifkan' : 'Terbitkan' }}
                                    </button>
                                </form>
                            </div>
                        </div>

                        {{-- Bagian Kelola Varian Warna per Produk (FR-03A & AC-32) --}}
                        <div class="pt-3 border-t border-slate-100 space-y-2.5">
                            <div class="text-xs font-semibold text-slate-700">Varian Warna ({{ $product->variants->where('is_active', true)->count() }} aktif dari {{ $product->variants->count() }} warna):</div>

                            <div class="flex flex-wrap items-center gap-2">
                                @foreach($product->variants as $variant)
                                    <div class="inline-flex items-center gap-2 px-2.5 py-1.5 rounded-lg border text-xs {{ $variant->is_active ? 'border-slate-200 bg-slate-50 text-slate-800' : 'border-slate-200 bg-slate-100 text-slate-400' }}">
                                        <span class="w-3.5 h-3.5 rounded-full border border-slate-300 flex-shrink-0" style="background-color: {{ $variant->color_hex }}"></span>
                                        <span class="font-medium {{ $variant->is_active ? '' : 'line-through' }}">{{ $variant->color_name }}</span>

                                        <form method="POST" action="{{ route('admin.variants.toggle', $variant) }}" class="inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit"
                                                    class="px-1.5 py-0.5 rounded text-[11px] font-semibold {{ $variant->is_active ? 'text-rose-600 hover:bg-rose-50' : 'text-emerald-700 hover:bg-emerald-50' }}"
                                                    title="{{ $variant->is_active ? 'Nonaktifkan warna ini' : 'Aktifkan warna ini' }}">
                                                {{ $variant->is_active ? 'Off' : 'On' }}
                                            </button>
                                        </form>

                                        <details class="relative">
                                            <summary class="cursor-pointer list-none text-[11px] font-semibold text-brand hover:underline">Ubah</summary>
                                            <form method="POST" action="{{ route('admin.variants.update', $variant) }}"
                                                  class="mt-2 p-2.5 rounded-lg border border-slate-200 bg-white shadow-lg flex items-center gap-2 z-20">
                                                @csrf
                                                @method('PUT')
                                                <input type="color" name="color_hex" value="{{ $variant->color_hex }}" class="w-7 h-7 rounded border border-slate-300 cursor-pointer">
                                                <input type="text" name="color_name" value="{{ $variant->color_name }}" required class="w-28 px-2 py-1 rounded border border-slate-300 text-xs text-slate-900">
                                                <button type="submit" class="px-2.5 py-1 rounded bg-brand text-white text-xs font-semibold">OK</button>
                                            </form>
                                        </details>
                                    </div>
                                @endforeach

                                <form method="POST" action="{{ route('admin.variants.store', $product) }}" class="inline-flex items-center gap-1.5 pl-1">
                                    @csrf
                                    <input type="color" name="color_hex" value="#0F213D" class="w-7 h-7 rounded border border-slate-300 cursor-pointer" title="Pilih warna">
                                    <input type="text" name="color_name" required placeholder="+ Warna baru..."
                                           class="w-32 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs focus:outline-none focus:ring-1 focus:ring-brand">
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-brand hover:bg-brand-dark text-white text-xs font-semibold transition">
                                        Tambah
                                    </button>
                                </form>
                            </div>
                        </div>

                        {{-- Daftar Batch PO Produk Ini (T-06: Progress Kuota, Edit Detail, Update Cepat & Tutup Batch) --}}
                        @if($product->batches->isNotEmpty())
                            <div class="space-y-2.5 pt-3 border-t border-slate-100">
                                <div class="text-xs font-semibold text-slate-700">Riwayat & Pengaturan Batch PO:</div>

                                @foreach($product->batches as $batch)
                                    @php
                                        $pct = $batch->quota_total > 0 ? min(100, round(($batch->allocated_units / $batch->quota_total) * 100)) : 0;
                                        $badgeClass = match($batch->status) {
                                            'open' => 'bg-emerald-100 text-emerald-800',
                                            'scheduled' => 'bg-amber-100 text-amber-800',
                                            default => 'bg-slate-200 text-slate-700',
                                        };
                                        $badgeText = match($batch->status) {
                                            'open' => 'Terbuka',
                                            'scheduled' => 'Terjadwal',
                                            default => 'Ditutup',
                                        };
                                    @endphp

                                    <div class="bg-slate-50 border border-slate-200/80 p-3.5 rounded-xl text-xs space-y-2.5">
                                        <div class="flex flex-wrap items-center justify-between gap-3">
                                            <div class="space-y-1">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="font-semibold text-slate-900">{{ $batch->batch_code }}</span>
                                                    <span class="text-slate-600">— {{ $batch->title }}</span>
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $badgeClass }}">{{ $badgeText }}</span>
                                                </div>
                                                <div class="text-slate-500">
                                                    Periode: {{ $batch->start_at->format('d M Y H:i') }} – {{ $batch->end_at->format('d M Y H:i') }} • Estimasi: {{ $batch->production_estimate }}
                                                </div>
                                            </div>

                                            <div class="flex items-center gap-2">
                                                <a href="{{ route('admin.products.index', ['edit_batch' => $batch->id]) }}"
                                                   class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 font-semibold text-brand transition">
                                                    Edit Detail
                                                </a>

                                                @if($batch->status !== 'closed')
                                                    <form method="POST" action="{{ route('admin.batches.close', $batch) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-rose-200 bg-white hover:bg-rose-50 font-semibold text-rose-700 transition">
                                                            Tutup Batch
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1">
                                            <div class="flex-1 space-y-1">
                                                <div class="flex justify-between text-[11px] text-slate-600">
                                                    <span>Teralokasi: <strong>{{ $batch->allocated_units }}</strong> / {{ $batch->quota_total }} pcs</span>
                                                    <span>Sisa Kuota: <strong>{{ $batch->remainingQuota() }} pcs</strong></span>
                                                </div>
                                                <div class="w-full h-1.5 rounded-full bg-slate-200 overflow-hidden">
                                                    <div class="h-full bg-brand rounded-full" style="width: {{ $pct }}%"></div>
                                                </div>
                                            </div>

                                            <form method="POST" action="{{ route('admin.batches.update', $batch) }}" class="flex items-center gap-2">
                                                @csrf
                                                @method('PATCH')
                                                <input type="number" name="quota_total" value="{{ $batch->quota_total }}" min="1" class="w-20 px-2 py-1.5 rounded-lg border border-slate-300 bg-white" title="Kuota Total">
                                                <select name="status" class="px-2 py-1.5 rounded-lg border border-slate-300 bg-white">
                                                    <option value="scheduled" {{ $batch->status === 'scheduled' ? 'selected' : '' }}>Terjadwal</option>
                                                    <option value="open" {{ $batch->status === 'open' ? 'selected' : '' }}>Terbuka</option>
                                                    <option value="closed" {{ $batch->status === 'closed' ? 'selected' : '' }}>Ditutup</option>
                                                </select>
                                                <button type="submit" class="px-3 py-1.5 rounded-lg bg-brand hover:bg-brand-dark text-white font-semibold transition">
                                                    Simpan
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endsection