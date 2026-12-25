<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\UserActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SessionController extends Controller
{
    public function index(): View
    {
        return view('auth.login', ['title' => 'Login']);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $credentials['email'] = strtolower(trim($credentials['email']));

        if (Auth::attempt($credentials)) {
            $request->session()->regenerate();

            UserActivityLog::record('login', Auth::id(), Auth::user()->name.' login ke sistem');

            return redirect()->intended('/database')->with('bisalogin', Auth::user()->name.' berhasil login');
        }

        $ip = $request->ip() ?? '-';
        $ua = Str::limit((string) $request->userAgent(), 120);

        UserActivityLog::record(
            'login_failed',
            null,
            "Percobaan login gagal untuk email: {$credentials['email']} (IP: {$ip}, UA: {$ua})"
        );

        return redirect('/sesi')->with('loginError', 'Login gagal, cek kembali email/password kamu');
    }

    public function logout(Request $request): RedirectResponse
    {
        if (Auth::check()) {
            $userName = Auth::user()->name;
            UserActivityLog::record('logout', Auth::id(), "{$userName} logout dari sistem");
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/sesi')->with('berhasil', 'Berhasil logout');
    }
}
