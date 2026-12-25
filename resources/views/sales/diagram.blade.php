@extends('layouts.app')

@section('content')
<div class="space-y-6">
    <h1 class="font-display text-2xl font-bold tracking-tight text-slate-800">Grafik & Performa Penjualan</h1>

    <!-- Filter -->
    
    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100 -mt-2">
        <form action="{{ route('diagram') }}" method="GET" class="flex flex-wrap items-end gap-3">
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-500">Tanggal spesifik</label>
                <input type="date" name="tanggal" value="{{ $filters['tanggal'] }}"
                       class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500">
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-500">Bulan</label>
                <select name="bulan" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500">
                    <option value="">Semua Bulan</option>
                    @foreach ($namaBulan as $angka => $nama)
                        <option value="{{ $angka }}" {{ (string) $filters['bulan'] === (string) $angka ? 'selected' : '' }}>{{ $nama }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-500">Tahun</label>
                <select name="tahun" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500">
                    <option value="">Semua Tahun</option>
                    @foreach ($tahunTersedia as $tahun)
                        <option value="{{ $tahun }}" {{ (string) $filters['tahun'] === (string) $tahun ? 'selected' : '' }}>{{ $tahun }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-500">Nama Perusahaan</label>
                <select name="nama_perusahaan" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500">
                    <option value="">Semua Perusahaan</option>
                    @foreach ($dropdown['NAMA_CUSTOMER'] as $nama)
                        <option value="{{ $nama }}" {{ ($filters['nama_perusahaan'] ?? '') === $nama ? 'selected' : '' }}>{{ $nama }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" data-loading-text="Menerapkan..." class="flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-indigo-700">
                @include('partials.icon', ['name' => 'filter', 'class' => 'h-4 w-4'])
                Terapkan Filter
            </button>
            @if (array_filter($filters))
                <a href="{{ route('diagram') }}" class="flex items-center gap-1 rounded-lg px-3 py-2 text-sm text-slate-500 hover:bg-slate-50">
                    @include('partials.icon', ['name' => 'x-mark', 'class' => 'h-4 w-4'])
                    Reset
                </a>
            @endif
        </form>
    </div>

    <!-- Ringkasan transaksi terbanyak — signature card -->
    <div class="overflow-hidden rounded-2xl bg-gradient-to-br from-[#0f1729] via-[#1a2540] to-indigo-900 p-6 shadow-sm">
        @if ($topCustomerName)
            <div class="flex flex-wrap items-start justify-between gap-6">
                <div class="flex items-start gap-4">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-white/10 text-amber-300">
                        @include('partials.icon', ['name' => 'trophy', 'class' => 'h-6 w-6'])
                    </div>
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wider text-indigo-300">Transaksi Terbanyak &middot; sesuai filter</p>
                        <h2 class="font-display mt-1 text-2xl font-bold tracking-tight text-white">{{ $topCustomerName }}</h2>
                        <span class="mt-2 inline-flex rounded-full bg-white/10 px-3 py-1 text-sm font-medium text-indigo-100">
                            {{ $topCustomerCount }} transaksi
                        </span>
                    </div>
                </div>
                <div class="flex gap-6 text-right">
                    <div>
                        <p class="text-xs uppercase tracking-wider text-indigo-300">Total Pendapatan</p>
                        <p class="font-display text-xl font-bold text-white">Rp {{ number_format($topCustomerRevenue, 0, ',', '.') }}</p>
                    </div>
                    @if ($isAdmin)
                        <div>
                            <p class="text-xs uppercase tracking-wider text-indigo-300">Total Keuntungan</p>
                            <p class="font-display text-xl font-bold text-emerald-300">Rp {{ number_format($topCustomerProfit, 0, ',', '.') }}</p>
                        </div>
                    @endif
                </div>
            </div>
        @else
            <p class="text-sm text-indigo-200">Belum ada data yang cocok dengan filter ini.</p>
        @endif
    </div>

    <!-- Perbandingan Month-over-Month (MoM) -->
    @if (!empty($mom))
        <div>
            <div class="mb-3 flex items-center justify-between">
                <h2 class="flex items-center gap-2 text-sm font-semibold text-slate-600">
                    @include('partials.icon', ['name' => 'chart-bar', 'class' => 'h-4 w-4 text-slate-400'])
                    Perbandingan Bulanan (MoM)
                </h2>
                <span class="text-xs text-slate-400">{{ $mom['current_label'] }} vs {{ $mom['previous_label'] }}</span>
            </div>
            <div class="grid grid-cols-1 gap-3 {{ $isAdmin ? 'sm:grid-cols-3' : 'sm:grid-cols-2' }}">
                <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100">
                    <div class="flex items-center justify-between">
                        <p class="text-xs font-medium text-slate-500">Transaksi ({{ $mom['current_label'] }})</p>
                        @if ($mom['transaksi']['delta_pct'] !== null)
                            <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $mom['transaksi']['delta_pct'] >= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' }}">
                                {{ $mom['transaksi']['delta_pct'] >= 0 ? '+' : '' }}{{ $mom['transaksi']['delta_pct'] }}%
                            </span>
                        @endif
                    </div>
                    <p class="font-display mt-1 text-xl font-bold text-slate-800">{{ number_format($mom['transaksi']['current'], 0, ',', '.') }}</p>
                    <p class="mt-0.5 text-xs text-slate-400">{{ $mom['previous_label'] }}: {{ number_format($mom['transaksi']['previous'], 0, ',', '.') }}</p>
                </div>

                <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100">
                    <div class="flex items-center justify-between">
                        <p class="text-xs font-medium text-slate-500">Pendapatan ({{ $mom['current_label'] }})</p>
                        @if ($mom['pendapatan']['delta_pct'] !== null)
                            <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $mom['pendapatan']['delta_pct'] >= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' }}">
                                {{ $mom['pendapatan']['delta_pct'] >= 0 ? '+' : '' }}{{ $mom['pendapatan']['delta_pct'] }}%
                            </span>
                        @endif
                    </div>
                    <p class="font-display mt-1 text-xl font-bold text-slate-800">Rp {{ number_format($mom['pendapatan']['current'], 0, ',', '.') }}</p>
                    <p class="mt-0.5 text-xs text-slate-400">{{ $mom['previous_label'] }}: Rp {{ number_format($mom['pendapatan']['previous'], 0, ',', '.') }}</p>
                </div>

                @if ($isAdmin && isset($mom['keuntungan']))
                    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100">
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-medium text-slate-500">Keuntungan ({{ $mom['current_label'] }})</p>
                            @if ($mom['keuntungan']['delta_pct'] !== null)
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $mom['keuntungan']['delta_pct'] >= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' }}">
                                    {{ $mom['keuntungan']['delta_pct'] >= 0 ? '+' : '' }}{{ $mom['keuntungan']['delta_pct'] }}%
                                </span>
                            @endif
                        </div>
                        <p class="font-display mt-1 text-xl font-bold text-emerald-700">Rp {{ number_format($mom['keuntungan']['current'], 0, ',', '.') }}</p>
                        <p class="mt-0.5 text-xs text-slate-400">{{ $mom['previous_label'] }}: Rp {{ number_format($mom['keuntungan']['previous'], 0, ',', '.') }}</p>
                    </div>
                @endif
            </div>
        </div>
    @endif

    {{-- Deteksi Anomali Margin Negatif (khusus Admin) --}}
    @if ($isAdmin && !empty($anomaliMargin) && $anomaliMargin['total'] > 0)
        <div class="overflow-hidden rounded-2xl bg-red-50/70 shadow-sm ring-1 ring-red-200">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-red-200/70 px-5 py-3.5">
                <div>
                    <h2 class="text-sm font-bold text-red-800">Deteksi Anomali Margin Negatif / Harga Jual &lt; HPP</h2>
                    <p class="text-xs text-red-600">
                        Ditemukan <strong>{{ number_format($anomaliMargin['total'], 0, ',', '.') }}</strong> transaksi anomali (menampilkan maks. 10 terbaru sesuai filter).
                    </p>
                </div>
                <span class="rounded-full bg-red-100 px-3 py-1 text-xs font-semibold text-red-700">
                    Total Margin Anomali: Rp {{ number_format($anomaliMargin['total_margin'], 0, ',', '.') }}
                </span>
            </div>
            <div class="overflow-x-auto bg-white">
                <table class="min-w-full divide-y divide-slate-100 text-xs">
                    <thead class="bg-slate-50 uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Tanggal</th>
                            <th class="px-4 py-2.5 text-left">ORG</th>
                            <th class="px-4 py-2.5 text-left">Customer</th>
                            <th class="px-4 py-2.5 text-left">Produk</th>
                            <th class="px-4 py-2.5 text-right">Harga Jual</th>
                            <th class="px-4 py-2.5 text-right">HPP</th>
                            <th class="px-4 py-2.5 text-right">Margin In/Ex</th>
                            <th class="px-4 py-2.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($anomaliMargin['items'] as $item)
                            <tr class="hover:bg-red-50/40">
                                <td class="px-4 py-2 tabular-nums">{{ \Carbon\Carbon::parse($item->Tanggal)->format('d/m/Y') }}</td>
                                <td class="px-4 py-2">{{ $item->ORG_CODE }}</td>
                                <td class="px-4 py-2 font-medium text-slate-700">{{ $item->NAMA_CUSTOMER }}</td>
                                <td class="px-4 py-2">{{ $item->KODE_PRODUK }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">Rp {{ number_format((float) $item->HARGA_JUAL, 0, ',', '.') }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">Rp {{ number_format((float) $item->HPP, 0, ',', '.') }}</td>
                                <td class="px-4 py-2 text-right font-semibold text-red-600 tabular-nums">
                                    Rp {{ number_format((float) $item->Margin_INPPN, 0, ',', '.') }} / {{ number_format((float) $item->Margin_EXPPN, 0, ',', '.') }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    <a href="{{ route('tampilkandata', $item->id) }}" class="font-medium text-indigo-600 hover:underline">Periksa</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($isAdmin)
        {{-- ================= CHART ADMIN (Helicopter View) ================= --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <div class="lg:col-span-2">
                <h2 class="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-600">
                    @include('partials.icon', ['name' => 'chart-bar', 'class' => 'h-4 w-4 text-slate-400'])
                    Tren Pendapatan vs Keuntungan
                </h2>
                <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100">
                    <canvas id="chartTrenAdmin" height="90"></canvas>
                </div>
            </div>
            <div>
                <h2 class="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-600">
                    @include('partials.icon', ['name' => 'building', 'class' => 'h-4 w-4 text-slate-400'])
                    Top Performa Cabang
                </h2>
                <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100">
                    <canvas id="chartTopCabang" height="260"></canvas>
                </div>
            </div>
            <div>
                <h2 class="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-600">
                    @include('partials.icon', ['name' => 'trophy', 'class' => 'h-4 w-4 text-slate-400'])
                    Top Customer Global
                </h2>
                <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100">
                    <canvas id="chartTopCustomerGlobal" height="260"></canvas>
                </div>
            </div>
            <div class="lg:col-span-2">
                <h2 class="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-600">
                    @include('partials.icon', ['name' => 'chart-bar', 'class' => 'h-4 w-4 text-slate-400'])
                    Komposisi Penjualan per Tipe Produk
                </h2>
                <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100">
                    <div class="mx-auto max-w-sm">
                        <canvas id="chartKomposisi"></canvas>
                    </div>
                </div>
            </div>
        </div>
    @else
        {{-- ================= CHART KARYAWAN (Fokus Cabang Sendiri) ================= --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <div class="lg:col-span-2">
                <h2 class="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-600">
                    @include('partials.icon', ['name' => 'chart-bar', 'class' => 'h-4 w-4 text-slate-400'])
                    Tren Transaksi Harian
                </h2>
                <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100">
                    <canvas id="chartTrenKaryawan" height="90"></canvas>
                </div>
            </div>
            <div>
                <h2 class="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-600">
                    @include('partials.icon', ['name' => 'trophy', 'class' => 'h-4 w-4 text-slate-400'])
                    Top Customer Cabang
                </h2>
                <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100">
                    <canvas id="chartTopCustomerCabang" height="260"></canvas>
                </div>
            </div>
            <div>
                <h2 class="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-600">
                    @include('partials.icon', ['name' => 'chart-bar', 'class' => 'h-4 w-4 text-slate-400'])
                    Produk Terlaris Cabang
                </h2>
                <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100">
                    <canvas id="chartProdukTerlaris" height="260"></canvas>
                </div>
            </div>
        </div>
    @endif

    <!-- Detail transaksi milik customer dengan transaksi terbanyak -->
    @if ($topCustomerName && $topCustomerTransactions)
        <div>
            <h2 class="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-600">
                @include('partials.icon', ['name' => 'eye', 'class' => 'h-4 w-4 text-slate-400'])
                Detail Transaksi &mdash; {{ $topCustomerName }}
            </h2>
            <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-100">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3 text-left">Tanggal</th>
                            <th class="px-4 py-3 text-left">Kode Produk</th>
                            <th class="px-4 py-3 text-right">Amount</th>
                            <th class="px-4 py-3 text-right">Harga Jual</th>
                            <th class="px-4 py-3 text-right">TRX</th>
                            <th class="px-4 py-3 text-left">Type Mitra</th>
                            @can('view-margin')
                                <th class="px-4 py-3 text-right">Margin In PPN</th>
                                <th class="px-4 py-3 text-right">Margin Ex PPN</th>
                            @endcan
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($topCustomerTransactions as $trx)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3 tabular-nums">{{ \Carbon\Carbon::parse($trx->Tanggal)->format('d/m/Y') }}</td>
                                <td class="px-4 py-3">{{ $trx->KODE_PRODUK }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ number_format((float) $trx->AMMOUNT, 0, ',', '.') }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ number_format((float) $trx->HARGA_JUAL, 0, ',', '.') }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ $trx->TRX }}</td>
                                <td class="px-4 py-3">{{ $trx->TYPE_MITRA }}</td>
                                @can('view-margin')
                                    <td class="px-4 py-3 text-right tabular-nums">{{ number_format((float) $trx->Margin_INPPN, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums">{{ number_format((float) $trx->Margin_EXPPN, 0, ',', '.') }}</td>
                                @endcan
                            </tr>
                        @endforeach
                    </tbody>
                    </table>
                </div>
                @if ($topCustomerTransactions->hasPages())
                    <div class="border-t border-slate-100 px-4 py-3">
                        {{ $topCustomerTransactions->links('vendor.pagination.custom') }}
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
<script>
// Pakai 'load' alih-alih DOMContentLoaded supaya chart nunggu layar 100% siap
window.addEventListener('load', function() {
    
    // Tunda sedikit untuk memastikan transisi layar mulus
    setTimeout(function() {
        
        // Palet warna baku
        const WARNA = {
            pendapatan: { line: 'rgb(79, 70, 229)', fill: 'rgba(79, 70, 229, 0.12)' },
            keuntungan: { line: 'rgb(16, 185, 129)', fill: 'rgba(16, 185, 129, 0.12)' },
            cabang: 'rgba(245, 158, 11, 0.75)',
            customer: 'rgba(99, 102, 241, 0.75)',
            komposisi: ['#6366f1', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4', '#ec4899', '#84cc16'],
        };

        const formatRupiah = (v) => 'Rp ' + new Intl.NumberFormat('id-ID').format(v);

        // 🌊 Fungsi Pembuat Jeda Ombak (Makin ke kanan/bawah makin telat)
        const jedaOmbak = (ctx) => {
            if (ctx.type === 'data') {
                return ctx.dataIndex * 150 + (ctx.datasetIndex * 200);
            }
            return 0;
        };

        // 1. ANIMASI NAIK: Khusus Bar Vertikal (Kuning) & Garis -> Tumbuh ke ATAS
        const ANIMASI_NAIK = {
            y: {
                duration: 1200,
                easing: 'easeOutQuart',
                delay: jedaOmbak
            }
        };

        // 2. ANIMASI SAMPING: Khusus Bar Horizontal (Ungu) -> Tumbuh ke SAMPING KANAN
        const ANIMASI_SAMPING = {
            x: {
                duration: 1200,
                easing: 'easeOutQuart',
                delay: jedaOmbak
            }
        };

        // 3. ANIMASI MUTER: Khusus Donat
        const ANIMASI_MUTER = {
            duration: 1200,
            easing: 'easeOutQuart',
            delay: jedaOmbak
        };

        const tooltipRupiah = {
            callbacks: { label: (ctx) => `${ctx.dataset.label}: ${formatRupiah(ctx.parsed.y ?? ctx.parsed.x ?? ctx.parsed)}` }
        };
        const tooltipAngka = {
            callbacks: { label: (ctx) => `${ctx.dataset.label || ctx.label}: ${new Intl.NumberFormat('id-ID').format(ctx.parsed.y ?? ctx.parsed.x ?? ctx.parsed)}` }
        };

        @if ($isAdmin)
            const trenHarian = @json($trenHarian);
            new Chart(document.getElementById('chartTrenAdmin'), {
                type: 'line',
                data: {
                    labels: Object.keys(trenHarian),
                    datasets: [
                        { label: 'Pendapatan', data: Object.values(trenHarian).map(v => v.pendapatan), borderColor: WARNA.pendapatan.line, backgroundColor: WARNA.pendapatan.fill, fill: true, tension: 0.3 },
                        { label: 'Keuntungan', data: Object.values(trenHarian).map(v => v.keuntungan), borderColor: WARNA.keuntungan.line, backgroundColor: WARNA.keuntungan.fill, fill: true, tension: 0.3 }
                    ]
                },
                // Gunakan ANIMASI_NAIK
                options: { animations: ANIMASI_NAIK, plugins: { tooltip: tooltipRupiah }, scales: { y: { beginAtZero: true, ticks: { callback: formatRupiah } } } },
            });

            const topCabang = @json($topCabang);
            new Chart(document.getElementById('chartTopCabang'), {
                type: 'bar',
                data: { labels: topCabang.map(c => c.org_code), datasets: [{ label: 'Jumlah Transaksi', data: topCabang.map(c => c.jumlah_transaksi), backgroundColor: WARNA.cabang, borderRadius: 6 }] },
                // Gunakan ANIMASI_NAIK (Warna Kuning)
                options: { animations: ANIMASI_NAIK, plugins: { tooltip: tooltipAngka }, scales: { y: { beginAtZero: true } } },
            });

            const topCustomerGlobal = @json($topCustomerGlobal);
            new Chart(document.getElementById('chartTopCustomerGlobal'), {
                type: 'bar',
                data: { labels: topCustomerGlobal.map(c => c.nama), datasets: [{ label: 'Pendapatan', data: topCustomerGlobal.map(c => c.pendapatan), backgroundColor: WARNA.customer, borderRadius: 6 }] },
                // Gunakan ANIMASI_SAMPING (Warna Ungu)
                options: { indexAxis: 'y', animations: ANIMASI_SAMPING, plugins: { tooltip: tooltipRupiah }, scales: { x: { beginAtZero: true, ticks: { callback: formatRupiah } } } },
            });

            const komposisi = @json($komposisiProduk);
            new Chart(document.getElementById('chartKomposisi'), {
                type: 'doughnut',
                data: { labels: Object.keys(komposisi), datasets: [{ data: Object.values(komposisi), backgroundColor: WARNA.komposisi }] },
                // Gunakan ANIMASI_MUTER
                options: { animation: ANIMASI_MUTER, plugins: { tooltip: tooltipAngka, legend: { position: 'bottom' } } },
            });
        @else
            const trenTransaksiHarian = @json($trenTransaksiHarian);
            new Chart(document.getElementById('chartTrenKaryawan'), {
                type: 'line',
                data: { labels: Object.keys(trenTransaksiHarian), datasets: [{ label: 'Jumlah Transaksi', data: Object.values(trenTransaksiHarian), borderColor: WARNA.pendapatan.line, backgroundColor: WARNA.pendapatan.fill, fill: true, tension: 0.3 }] },
                options: { animations: ANIMASI_NAIK, plugins: { tooltip: tooltipAngka }, scales: { y: { beginAtZero: true } } },
            });

            const topCustomerCabang = @json($topCustomerCabang);
            new Chart(document.getElementById('chartTopCustomerCabang'), {
                type: 'bar',
                data: { labels: topCustomerCabang.map(c => c.nama), datasets: [{ label: 'Pendapatan', data: topCustomerCabang.map(c => c.pendapatan), backgroundColor: WARNA.customer, borderRadius: 6 }] },
                options: { indexAxis: 'y', animations: ANIMASI_SAMPING, plugins: { tooltip: tooltipRupiah }, scales: { x: { beginAtZero: true, ticks: { callback: formatRupiah } } } },
            });

            const produkTerlaris = @json($produkTerlarisCabang);
            new Chart(document.getElementById('chartProdukTerlaris'), {
                type: 'doughnut',
                data: { labels: Object.keys(produkTerlaris), datasets: [{ data: Object.values(produkTerlaris), backgroundColor: WARNA.komposisi }] },
                options: { animation: ANIMASI_MUTER, plugins: { tooltip: tooltipAngka, legend: { position: 'bottom' } } },
            });
        @endif
        
    }, 400);
});
</script>
@endsection