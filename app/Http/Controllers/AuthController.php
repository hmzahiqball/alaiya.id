<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login', ['activeTab' => 'login']);
    }

    public function showRegister(): View
    {
        return view('auth.login', ['activeTab' => 'register']);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (!Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withErrors(['email' => 'Email atau kata sandi tidak sesuai.'])
                ->withInput($request->only('email', 'auth_tab'));
        }

        $request->session()->regenerate();

        $intended = session()->pull('url.intended');

        // Jika role Admin -> arahkan ke Panel Admin
        if ($request->user()->isAdmin()) {
            $target = ($intended && str_contains($intended, '/admin'))
                ? $intended
                : route('admin.products.index');

            return redirect()->to($target)
                ->with('success', 'Selamat datang di Panel Admin alaiya.id.');
        }

        // Jika role Pelanggan -> kembali ke halaman tujuan (selain /admin) atau ke Keranjang / Pesanan Saya
        if ($intended && !str_contains($intended, '/admin')) {
            return redirect()->to($intended)
                ->with('success', 'Selamat datang kembali, ' . $request->user()->name . '.');
        }

        return redirect()->route(session()->has('cart.items') ? 'checkout.index' : 'orders.index')
            ->with('success', 'Selamat datang kembali, ' . $request->user()->name . '.');
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        // BR-01: Registrasi publik selalu menghasilkan akun Pelanggan (customer)
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password' => Hash::make($data['password']),
            'role' => 'customer',
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route(session()->has('cart.items') ? 'checkout.index' : 'catalog.index')
            ->with('success', 'Akun pelanggan berhasil dibuat.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'Anda telah keluar dari akun.');
    }

    public function editProfile(): View
    {
        return view('customer.profile', ['user' => Auth::user()]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'postal_code' => ['nullable', 'string', 'max:20'],
        ]);

        $request->user()->update($data);

        return back()->with('success', 'Profil berhasil diperbarui.');
    }
}