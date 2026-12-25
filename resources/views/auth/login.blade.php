@extends('layouts.guest')

@section('heading', 'Masuk ke akun kamu')

@section('content')
    @if (session('berhasil'))
        <div class="mb-4 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-700">{{ session('berhasil') }}</div>
    @endif
    @if (session('loginError'))
        <div class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{{ session('loginError') }}</div>
    @endif

    <form action="/sesi/login" method="POST" class="space-y-4">
        @csrf
        <div>
            <label for="login-email" class="mb-1 block text-sm font-medium text-slate-700">Email</label>
            <input id="login-email" type="email" name="email" required autofocus value="{{ old('email') }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500">
            @error('email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="login-password" class="mb-1 block text-sm font-medium text-slate-700">Password</label>
            <input id="login-password" type="password" name="password" required
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500">
        </div>
        <button type="submit" data-loading-text="Masuk..." class="flex w-full items-center justify-center gap-2 rounded-lg bg-indigo-600 py-2.5 text-sm font-semibold text-white transition hover:bg-indigo-700">
            Login
        </button>
    </form>

    @if (config('app.demo_mode'))
        <div class="mt-5 rounded-xl border border-indigo-100 bg-indigo-50/60 p-3.5 text-xs text-slate-700">
            <div class="mb-2 flex items-center justify-between">
                <span class="font-semibold text-indigo-900">Mode Demo Portofolio</span>
                <span class="rounded-full bg-white px-2 py-0.5 text-[11px] font-medium text-indigo-600 ring-1 ring-indigo-100">Klik untuk isi otomatis</span>
            </div>
            <div class="space-y-1.5">
                @foreach ([
                    ['label' => 'Admin (Global + Margin)', 'email' => 'admin@visualdata.test'],
                    ['label' => 'Karyawan Cabang JKT', 'email' => 'karyawan.jkt@visualdata.test'],
                    ['label' => 'Karyawan Cabang BDG', 'email' => 'karyawan.bdg@visualdata.test'],
                ] as $preset)
                    <button
                        type="button"
                        data-demo-email="{{ $preset['email'] }}"
                        onclick="document.getElementById('login-email').value = this.dataset.demoEmail; document.getElementById('login-password').value = 'Password123';"
                        class="flex w-full items-center justify-between rounded-lg bg-white px-3 py-2 text-left transition hover:bg-indigo-600 hover:text-white ring-1 ring-slate-200/80"
                    >
                        <span class="font-medium">{{ $preset['label'] }}</span>
                        <span class="font-mono text-[11px] opacity-75">{{ $preset['email'] }}</span>
                    </button>
                @endforeach
            </div>
            <p class="mt-2 text-[11px] text-slate-500">Password semua akun demo: <code class="rounded bg-white px-1 py-0.5 font-mono text-slate-700">Password123</code></p>
        </div>
    @endif
@endsection
