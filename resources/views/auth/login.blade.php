@extends('layouts.app')

@section('title', 'Masuk atau Daftar Akun — alaiya.id')

@section('content')
    @php
        $currentTab = old('auth_tab', $activeTab ?? 'login');
    @endphp

    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16">
        <div class="max-w-md mx-auto bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8 space-y-6">
            {{-- Header Kartu (Sesuai Figma Tampilan 6) --}}
            <div>
                <h1 class="font-display font-bold text-2xl text-slate-900">Masuk atau Daftar Akun</h1>
                <p class="text-sm text-slate-600 mt-1.5 leading-relaxed">
                    Login diperlukan untuk checkout PO, mengunggah bukti pembayaran, melacak pesanan, dan live chat dengan admin (BR-01).
                </p>
            </div>

            {{-- Tab Switcher: Masuk | Daftar Baru --}}
            <div class="grid grid-cols-2 gap-1 p-1 rounded-xl bg-slate-100 border border-slate-200/80">
                <button type="button"
                        id="tab-btn-login"
                        onclick="switchAuthTab('login')"
                        class="py-2 px-3 rounded-lg text-sm transition {{ $currentTab === 'login' ? 'bg-white text-brand font-semibold shadow-sm' : 'text-slate-600 hover:text-slate-900 font-medium' }}">
                    Masuk Akun
                </button>
                <button type="button"
                        id="tab-btn-register"
                        onclick="switchAuthTab('register')"
                        class="py-2 px-3 rounded-lg text-sm transition {{ $currentTab === 'register' ? 'bg-white text-brand font-semibold shadow-sm' : 'text-slate-600 hover:text-slate-900 font-medium' }}">
                    Daftar Baru
                </button>
            </div>

            {{-- Panel 1: Form Masuk (Pelanggan & Admin) --}}
            <form id="panel-login"
                  method="POST"
                  action="{{ route('login.post') }}"
                  class="space-y-4 {{ $currentTab === 'login' ? '' : 'hidden' }}">
                @csrf
                <input type="hidden" name="auth_tab" value="login">

                <div>
                    <label for="login_email" class="block text-sm font-medium text-slate-800 mb-1">Email</label>
                    <input id="login_email"
                           name="email"
                           type="email"
                           value="{{ $currentTab === 'login' ? old('email') : '' }}"
                           placeholder="siti@mahasiswa.ac.id"
                           required
                           class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand">
                </div>

                <div>
                    <label for="login_password" class="block text-sm font-medium text-slate-800 mb-1">Kata Sandi</label>
                    <input id="login_password"
                           name="password"
                           type="password"
                           placeholder="••••••••••••"
                           required
                           class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand">
                </div>

                <div class="flex items-center justify-between text-xs text-slate-600">
                    <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                        <input type="checkbox" name="remember" class="rounded border-slate-300 text-brand focus:ring-brand">
                        <span>Ingat saya di perangkat ini</span>
                    </label>
                </div>

                <button type="submit"
                        class="w-full py-3 rounded-lg bg-brand hover:bg-brand-dark text-white font-semibold text-sm transition shadow-sm">
                    Masuk & Lanjut Checkout
                </button>

                <p class="text-xs text-center text-slate-500 pt-1">
                    Akun Pelanggan maupun Admin masuk melalui formulir ini dan diarahkan otomatis sesuai peran.
                </p>
            </form>

            {{-- Panel 2: Form Daftar Pelanggan Baru --}}
            <form id="panel-register"
                  method="POST"
                  action="{{ route('register.post') }}"
                  class="space-y-4 {{ $currentTab === 'register' ? '' : 'hidden' }}">
                @csrf
                <input type="hidden" name="auth_tab" value="register">

                <div>
                    <label for="reg_name" class="block text-sm font-medium text-slate-800 mb-1">Nama Lengkap</label>
                    <input id="reg_name"
                           name="name"
                           type="text"
                           value="{{ old('name') }}"
                           placeholder="Siti Aisyah"
                           required
                           class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand">
                </div>

                <div>
                    <label for="reg_email" class="block text-sm font-medium text-slate-800 mb-1">Email</label>
                    <input id="reg_email"
                           name="email"
                           type="email"
                           value="{{ $currentTab === 'register' ? old('email') : '' }}"
                           placeholder="nama@email.com"
                           required
                           class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand">
                </div>

                <div>
                    <label for="reg_phone" class="block text-sm font-medium text-slate-800 mb-1">Nomor WhatsApp</label>
                    <input id="reg_phone"
                           name="phone"
                           type="text"
                           value="{{ old('phone') }}"
                           placeholder="0812-xxxx-xxxx"
                           required
                           class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="reg_password" class="block text-sm font-medium text-slate-800 mb-1">Kata Sandi</label>
                        <input id="reg_password"
                               name="password"
                               type="password"
                               placeholder="Min. 6 karakter"
                               required
                               class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand">
                    </div>
                    <div>
                        <label for="reg_password_confirmation" class="block text-sm font-medium text-slate-800 mb-1">Ulangi Sandi</label>
                        <input id="reg_password_confirmation"
                               name="password_confirmation"
                               type="password"
                               placeholder="Ketik ulang"
                               required
                               class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-slate-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand">
                    </div>
                </div>

                <button type="submit"
                        class="w-full py-3 rounded-lg bg-brand hover:bg-brand-dark text-white font-semibold text-sm transition shadow-sm">
                    Daftar & Mulai Pesan PO
                </button>

                <p class="text-xs text-center text-slate-500 pt-1">
                    Pendaftaran publik selalu menghasilkan akun Pelanggan (BR-01).
                </p>
            </form>
        </div>
    </section>

    <script>
        function switchAuthTab(tab) {
            const isLogin = tab === 'login';
            const panelLogin = document.getElementById('panel-login');
            const panelRegister = document.getElementById('panel-register');
            const btnLogin = document.getElementById('tab-btn-login');
            const btnRegister = document.getElementById('tab-btn-register');

            const activeClasses = ['bg-white', 'text-brand', 'font-semibold', 'shadow-sm'];
            const inactiveClasses = ['text-slate-600', 'hover:text-slate-900', 'font-medium'];

            panelLogin.classList.toggle('hidden', !isLogin);
            panelRegister.classList.toggle('hidden', isLogin);

            if (isLogin) {
                btnLogin.classList.add(...activeClasses);
                btnLogin.classList.remove(...inactiveClasses);
                btnRegister.classList.remove(...activeClasses);
                btnRegister.classList.add(...inactiveClasses);
                window.history.replaceState(null, '', '{{ route('login', [], false) }}');
            } else {
                btnRegister.classList.add(...activeClasses);
                btnRegister.classList.remove(...inactiveClasses);
                btnLogin.classList.remove(...activeClasses);
                btnLogin.classList.add(...inactiveClasses);
                window.history.replaceState(null, '', '{{ route('register', [], false) }}');
            }
        }
    </script>
@endsection