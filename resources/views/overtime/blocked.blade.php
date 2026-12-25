@extends('layouts.guest')

@section('heading', 'Di Luar Jam Kerja')

@section('content')
    <div class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-700 ring-1 ring-amber-100">
        Akses ke sistem ini dibatasi jam <strong>{{ $workingHoursLabel ?? '07:00–18:00' }}</strong> buat akun biasa.
        Sekarang jam <strong>{{ now()->format('H:i') }}</strong>.
    </div>

    @if (session('success'))
        <div class="mb-4 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-700">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{{ session('error') }}</div>
    @endif

    @if (!empty($pendingOvertime))
        <div class="rounded-lg bg-indigo-50 px-4 py-4 text-sm text-indigo-800 ring-1 ring-indigo-100">
            <p class="font-semibold">Pengajuan lembur sedang menunggu persetujuan Admin</p>
            <p class="mt-1 text-xs text-indigo-600">
                Durasi diajukan: {{ $pendingOvertime->duration_minutes }} menit &mdash; Alasan: "{{ $pendingOvertime->reason }}"
            </p>
            <p class="mt-2 text-xs text-slate-500">Refresh halaman ini setelah Admin menyetujui pengajuanmu.</p>
        </div>
    @else
        <form action="{{ route('overtime.store') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Alasan Lembur</label>
                <textarea name="reason" rows="3" required placeholder="Jelasin kenapa perlu akses sekarang..."
                          class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"></textarea>
                @error('reason')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Durasi Tambahan</label>
                <select name="duration_minutes" required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500">
                    <option value="30">30 menit</option>
                    <option value="60">1 jam</option>
                    <option value="120" selected>2 jam</option>
                    <option value="240">4 jam</option>
                </select>
                @error('duration_minutes')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="w-full rounded-lg bg-indigo-600 py-2.5 text-sm font-semibold text-white transition hover:bg-indigo-700">
                {{ !empty($requiresApproval) ? 'Ajukan Persetujuan Lembur' : 'Minta Akses Lembur' }}
            </button>
        </form>
    @endif
    <form action="{{ route('sesi.logout') }}" method="POST" class="mt-4 text-center text-sm text-slate-500">
        @csrf
        <button type="submit" class="font-medium text-slate-600 hover:underline">Logout aja</button>
    </form>
@endsection
