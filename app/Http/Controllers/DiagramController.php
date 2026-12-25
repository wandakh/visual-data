<?php

namespace App\Http\Controllers;

use App\Models\SalesRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DiagramController extends Controller
{
    private const NAMA_BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public function diagram(Request $request): View
    {
        $user = auth()->user();
        $isAdmin = $user->isAdmin();
        $canViewMargin = $user->can('view-margin');

        $tanggal = $request->input('tanggal');
        $bulan = $request->input('bulan');
        $tahun = $request->input('tahun');
        $namaPerusahaan = $request->input('nama_perusahaan');

        $baseQuery = function () use ($user, $tanggal, $bulan, $tahun, $namaPerusahaan) {
            $query = SalesRecord::forUser($user);

            if ($tanggal) {
                $query->where('Tanggal', '>=', $tanggal)
                    ->where('Tanggal', '<=', $tanggal.' 23:59:59');
            } elseif ($tahun && $bulan) {
                $y = (int) $tahun;
                $m = max(1, min(12, (int) $bulan));
                $monthStart = Carbon::create($y, $m, 1);
                $query->where('Tanggal', '>=', $monthStart->format('Y-m-d'))
                    ->where('Tanggal', '<=', $monthStart->copy()->endOfMonth()->format('Y-m-d').' 23:59:59');
            } elseif ($tahun) {
                $y = (int) $tahun;
                $query->where('Tanggal', '>=', sprintf('%04d-01-01', $y))
                    ->where('Tanggal', '<=', sprintf('%04d-12-31 23:59:59', $y));
            } elseif ($bulan) {
                $m = str_pad((string) max(1, min(12, (int) $bulan)), 2, '0', STR_PAD_LEFT);
                $query->whereRaw('SUBSTR(Tanggal, 6, 2) = ?', [$m]);
            }

            if ($namaPerusahaan) {
                $query->where('NAMA_CUSTOMER', $namaPerusahaan);
            }

            return $query;
        };

        $hargaExpr = SalesRecord::numericSqlExpr('HARGA_JUAL');
        $marginInExpr = SalesRecord::numericSqlExpr('Margin_INPPN');
        $marginExExpr = SalesRecord::numericSqlExpr('Margin_EXPPN');

        // Ringkasan "Transaksi Terbanyak" langsung via SQL (tidak memuat 200k+ baris ke RAM)
        $topCustomerSelect = "NAMA_CUSTOMER, COUNT(*) as total_trx, COALESCE(SUM({$hargaExpr}), 0) as total_pendapatan";
        if ($canViewMargin) {
            $topCustomerSelect .= ", COALESCE(SUM({$marginInExpr} + {$marginExExpr}), 0) as total_keuntungan";
        }

        $topCustomerRow = $baseQuery()
            ->selectRaw($topCustomerSelect)
            ->groupBy('NAMA_CUSTOMER')
            ->orderByDesc('total_trx')
            ->first();

        $topCustomerName = $topCustomerRow?->NAMA_CUSTOMER;
        $topCustomerCount = (int) ($topCustomerRow?->total_trx ?? 0);
        $topCustomerRevenue = (float) ($topCustomerRow?->total_pendapatan ?? 0);
        $topCustomerProfit = $canViewMargin ? (float) ($topCustomerRow?->total_keuntungan ?? 0) : null;

        $detailColumns = ['id', 'Tanggal', 'KODE_PRODUK', 'AMMOUNT', 'HARGA_JUAL', 'TRX', 'TYPE_MITRA'];
        if ($canViewMargin) {
            array_push($detailColumns, 'Margin_INPPN', 'Margin_EXPPN');
        }

        $topCustomerTransactions = $topCustomerName
            ? $baseQuery()
                ->where('NAMA_CUSTOMER', $topCustomerName)
                ->select($detailColumns)
                ->orderByDesc('Tanggal')
                ->paginate(25)
                ->withQueryString()
            : null;

        $dropdown['NAMA_CUSTOMER'] = SalesRecord::customerOptions($user);

        $yearExpr = SalesRecord::dateYearSqlExpr('Tanggal');
        $tahunTersedia = SalesRecord::forUser($user)
            ->selectRaw("DISTINCT {$yearExpr} as tahun")
            ->whereRaw('LENGTH(Tanggal) >= 4')
            ->orderByDesc('tahun')
            ->pluck('tahun')
            ->filter(fn ($y) => ctype_digit((string) $y))
            ->values();

        $mom = $this->monthOverMonthComparison($user, $canViewMargin, $tanggal, $bulan, $tahun, $namaPerusahaan);
        $anomaliMargin = $canViewMargin ? $this->negativeMarginAnomalies($baseQuery) : null;

        $data = [
            'topCustomerName' => $topCustomerName,
            'topCustomerCount' => $topCustomerCount,
            'topCustomerRevenue' => $topCustomerRevenue,
            'topCustomerProfit' => $topCustomerProfit,
            'topCustomerTransactions' => $topCustomerTransactions,
            'dropdown' => $dropdown,
            'namaBulan' => self::NAMA_BULAN,
            'tahunTersedia' => $tahunTersedia,
            'filters' => compact('tanggal', 'bulan', 'tahun', 'namaPerusahaan'),
            'title' => 'Analitik',
            'isAdmin' => $isAdmin,
            'mom' => $mom,
            'anomaliMargin' => $anomaliMargin,
        ];

        if ($isAdmin) {
            return view('sales.diagram', array_merge($data, $this->chartsAdmin($baseQuery)));
        }

        return view('sales.diagram', array_merge($data, $this->chartsKaryawan($baseQuery)));
    }

    private function monthOverMonthComparison(
        User $user,
        bool $isAdmin,
        ?string $tanggal,
        ?string $bulan,
        ?string $tahun,
        ?string $namaPerusahaan,
    ): array {
        if ($tanggal) {
            $refMonth = Carbon::parse($tanggal)->startOfMonth();
        } elseif ($tahun && $bulan) {
            $refMonth = Carbon::create((int) $tahun, max(1, min(12, (int) $bulan)), 1)->startOfMonth();
        } elseif ($tahun) {
            $refMonth = Carbon::create((int) $tahun, now()->month, 1)->startOfMonth();
        } elseif ($bulan) {
            $refMonth = Carbon::create(now()->year, max(1, min(12, (int) $bulan)), 1)->startOfMonth();
        } else {
            $refMonth = now()->startOfMonth();
        }

        $prevMonth = $refMonth->copy()->subMonth();

        $hargaExpr = SalesRecord::numericSqlExpr('HARGA_JUAL');
        $marginInExpr = SalesRecord::numericSqlExpr('Margin_INPPN');
        $marginExExpr = SalesRecord::numericSqlExpr('Margin_EXPPN');

        $select = "COUNT(*) as transaksi, COALESCE(SUM({$hargaExpr}), 0) as pendapatan";
        if ($isAdmin) {
            $select .= ", COALESCE(SUM({$marginInExpr} + {$marginExExpr}), 0) as keuntungan";
        }

        $queryMonth = function (Carbon $month) use ($user, $namaPerusahaan, $select) {
            $start = $month->copy()->startOfMonth()->format('Y-m-d');
            $end = $month->copy()->endOfMonth()->format('Y-m-d').' 23:59:59';

            return SalesRecord::forUser($user)
                ->when($namaPerusahaan, fn ($q) => $q->where('NAMA_CUSTOMER', $namaPerusahaan))
                ->where('Tanggal', '>=', $start)
                ->where('Tanggal', '<=', $end)
                ->selectRaw($select)
                ->first();
        };

        $curr = $queryMonth($refMonth);
        $prev = $queryMonth($prevMonth);

        $pct = static function (float $current, float $previous): ?float {
            if ($previous == 0.0) {
                return null;
            }

            return round((($current - $previous) / abs($previous)) * 100, 1);
        };

        $currTrx = (int) ($curr->transaksi ?? 0);
        $prevTrx = (int) ($prev->transaksi ?? 0);
        $currRev = (float) ($curr->pendapatan ?? 0);
        $prevRev = (float) ($prev->pendapatan ?? 0);

        $result = [
            'current_label' => self::NAMA_BULAN[$refMonth->month].' '.$refMonth->year,
            'previous_label' => self::NAMA_BULAN[$prevMonth->month].' '.$prevMonth->year,
            'transaksi' => [
                'current' => $currTrx,
                'previous' => $prevTrx,
                'delta_pct' => $pct($currTrx, $prevTrx),
            ],
            'pendapatan' => [
                'current' => $currRev,
                'previous' => $prevRev,
                'delta_pct' => $pct($currRev, $prevRev),
            ],
        ];

        if ($isAdmin) {
            $currProfit = (float) ($curr->keuntungan ?? 0);
            $prevProfit = (float) ($prev->keuntungan ?? 0);
            $result['keuntungan'] = [
                'current' => $currProfit,
                'previous' => $prevProfit,
                'delta_pct' => $pct($currProfit, $prevProfit),
            ];
        }

        return $result;
    }

    private function negativeMarginAnomalies(\Closure $baseQuery): array
    {
        $hargaExpr = SalesRecord::numericSqlExpr('HARGA_JUAL');
        $hppExpr = SalesRecord::numericSqlExpr('HPP');
        $marginInExpr = SalesRecord::numericSqlExpr('Margin_INPPN');
        $marginExExpr = SalesRecord::numericSqlExpr('Margin_EXPPN');

        $anomalyQuery = fn () => $baseQuery()->whereRaw(
            "({$marginInExpr} < 0 OR {$marginExExpr} < 0 OR ({$hppExpr} > 0 AND {$hargaExpr} < {$hppExpr}))"
        );

        $summary = $anomalyQuery()
            ->selectRaw("COUNT(*) as total, COALESCE(SUM({$marginInExpr} + {$marginExExpr}), 0) as total_margin")
            ->first();

        $total = (int) ($summary->total ?? 0);

        $items = $total > 0
            ? $anomalyQuery()
                ->select(['id', 'Tanggal', 'ORG_CODE', 'NAMA_CUSTOMER', 'KODE_PRODUK', 'HARGA_JUAL', 'HPP', 'Margin_INPPN', 'Margin_EXPPN'])
                ->orderByDesc('Tanggal')
                ->limit(10)
                ->get()
            : collect();

        return [
            'total' => $total,
            'total_margin' => (float) ($summary->total_margin ?? 0),
            'items' => $items,
        ];
    }

    /**
     * Admin: helicopter view — tren pendapatan vs keuntungan GLOBAL, ranking
     * antar cabang, top customer GLOBAL (lintas cabang), komposisi produk.
     */
    private function chartsAdmin(\Closure $baseQuery): array
    {
        $dayExpr = SalesRecord::dateDaySqlExpr('Tanggal');
        $hargaExpr = SalesRecord::numericSqlExpr('HARGA_JUAL');
        $marginInExpr = SalesRecord::numericSqlExpr('Margin_INPPN');
        $marginExExpr = SalesRecord::numericSqlExpr('Margin_EXPPN');

        $trenHarian = $baseQuery()
            ->selectRaw("{$dayExpr} as hari, ROUND(COALESCE(SUM({$hargaExpr}), 0)) as pendapatan, ROUND(COALESCE(SUM({$marginInExpr} + {$marginExExpr}), 0)) as keuntungan")
            ->groupByRaw($dayExpr)
            ->orderBy('hari')
            ->get()
            ->mapWithKeys(fn ($row) => [
                $row->hari => [
                    'pendapatan' => (float) $row->pendapatan,
                    'keuntungan' => (float) $row->keuntungan,
                ],
            ]);

        $topCabang = $baseQuery()
            ->selectRaw("ORG_CODE as org_code, COUNT(*) as jumlah_transaksi, ROUND(COALESCE(SUM({$hargaExpr}), 0)) as pendapatan")
            ->groupBy('ORG_CODE')
            ->orderByDesc('jumlah_transaksi')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'org_code' => $row->org_code,
                'jumlah_transaksi' => (int) $row->jumlah_transaksi,
                'pendapatan' => (float) $row->pendapatan,
            ])
            ->values();

        $topCustomerGlobal = $baseQuery()
            ->selectRaw("NAMA_CUSTOMER as nama, ROUND(COALESCE(SUM({$hargaExpr}), 0)) as pendapatan")
            ->groupBy('NAMA_CUSTOMER')
            ->orderByDesc('pendapatan')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'nama' => $row->nama,
                'pendapatan' => (float) $row->pendapatan,
            ])
            ->values();

        $komposisiProduk = $baseQuery()
            ->selectRaw("COALESCE(NULLIF(TRIM(Type_Produk), ''), 'Lainnya') as tipe, COUNT(*) as total")
            ->groupByRaw("COALESCE(NULLIF(TRIM(Type_Produk), ''), 'Lainnya')")
            ->orderByDesc('total')
            ->limit(8)
            ->pluck('total', 'tipe')
            ->map(fn ($total) => (int) $total);

        return compact('trenHarian', 'topCabang', 'topCustomerGlobal', 'komposisiProduk');
    }

    /**
     * Karyawan: fokus ke cabang sendiri. $baseQuery udah otomatis kefilter ke
     * ORG_CODE mereka lewat scopeForUser. Data margin/keuntungan SENGAJA gak
     * dihitung/dikirim sama sekali.
     */
    private function chartsKaryawan(\Closure $baseQuery): array
    {
        $dayExpr = SalesRecord::dateDaySqlExpr('Tanggal');
        $hargaExpr = SalesRecord::numericSqlExpr('HARGA_JUAL');

        $trenTransaksiHarian = $baseQuery()
            ->selectRaw("{$dayExpr} as hari, COUNT(*) as total")
            ->groupByRaw($dayExpr)
            ->orderBy('hari')
            ->pluck('total', 'hari')
            ->map(fn ($total) => (int) $total);

        $topCustomerCabang = $baseQuery()
            ->selectRaw("NAMA_CUSTOMER as nama, ROUND(COALESCE(SUM({$hargaExpr}), 0)) as pendapatan")
            ->groupBy('NAMA_CUSTOMER')
            ->orderByDesc('pendapatan')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'nama' => $row->nama,
                'pendapatan' => (float) $row->pendapatan,
            ])
            ->values();

        $produkTerlarisCabang = $baseQuery()
            ->selectRaw("COALESCE(NULLIF(TRIM(Type_Produk), ''), 'Lainnya') as tipe, COUNT(*) as total")
            ->groupByRaw("COALESCE(NULLIF(TRIM(Type_Produk), ''), 'Lainnya')")
            ->orderByDesc('total')
            ->limit(8)
            ->pluck('total', 'tipe')
            ->map(fn ($total) => (int) $total);

        return compact('trenTransaksiHarian', 'topCustomerCabang', 'produkTerlarisCabang');
    }
}
