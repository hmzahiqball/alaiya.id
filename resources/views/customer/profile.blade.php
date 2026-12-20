@extends('layouts.app')

@section('title', 'Profil Saya — alaiya.id')

@section('content')
    <section class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-12 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h1 class="font-display font-bold text-2xl sm:text-3xl text-slate-900">Profil Akun</h1>
                <p class="text-sm text-slate-600 mt-1">Data kontak dan alamat ini otomatis digunakan untuk mempercepat proses Checkout PO.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('profile.update') }}" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8 space-y-4">
            @csrf
            @method('PUT')

            <div>
                <label for="prof_name" class="block text-sm font-medium text-slate-800 mb-1">Nama Lengkap</label>
                <input id="prof_name" name="name" type="text" value="{{ old('name', $user->name) }}" required
                       class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-slate-800 mb-1">Email (Tetap)</label>
                    <input type="email" value="{{ $user->email }}" disabled
                           class="w-full px-3.5 py-2.5 rounded-lg border border-slate-200 bg-slate-100 text-sm text-slate-500 cursor-not-allowed">
                </div>
                <div>
                    <label for="prof_phone" class="block text-sm font-medium text-slate-800 mb-1">Nomor Telepon / WhatsApp</label>
                    <input id="prof_phone" name="phone" type="text" value="{{ old('phone', $user->phone) }}" placeholder="0812-xxxx-xxxx"
                           class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand">
                </div>
            </div>

            <div>
                <label for="prof_address" class="block text-sm font-medium text-slate-800 mb-1">Alamat Pengiriman Default</label>
                <textarea id="prof_address" name="address" rows="3" placeholder="Nama jalan, nomor rumah, kecamatan, kota..."
                          class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand">{{ old('address', $user->address) }}</textarea>
            </div>

            <div>
                <label for="prof_postal" class="block text-sm font-medium text-slate-800 mb-1">Kode Pos</label>
                <input id="prof_postal" name="postal_code" type="text" value="{{ old('postal_code', $user->postal_code) }}" placeholder="40153"
                       class="w-40 px-3.5 py-2.5 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand">
            </div>

            <div class="pt-2 flex flex-wrap items-center justify-between gap-3">
                <a href="{{ route('orders.index') }}" class="text-sm font-medium text-slate-600 hover:text-brand transition">
                    ← Lihat Pesanan PO Saya
                </a>
                <button type="submit" class="px-6 py-2.5 rounded-lg bg-brand hover:bg-brand-dark text-white font-semibold text-sm transition shadow-sm">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </section>
@endsection