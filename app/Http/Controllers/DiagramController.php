<?php

namespace App\Http\Controllers;

use App\Models\SalesRecord;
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

        $tanggal = $request->input('tanggal');
        $bulan = $request->input('bulan');
        $tahun = $request->input('tahun');
        $namaPerusahaan = $request->input('nama_perusahaan');

        $baseQuery = function () use ($user, $tanggal, $bulan, $tahun, $namaPerusahaan) {
            $query = SalesRecord::forUser($user);

            if ($tanggal) {
                $query->where('Tanggal', '>=', $tanggal)
                    ->where('Tanggal', '<=', $tanggal . ' 23:59:59');
            } elseif ($tahun && $bulan) {
                $y = (int) $tahun;
                $m = (int) $bulan;
                $query->where('Tanggal', '>=', sprintf('%04d-%02d-01', $y, $m))
                    ->where('Tanggal', '<=', sprintf('%04d-%02d-31 23:59:59', $y, $m));
            } elseif ($tahun) {
                $y = (int) $tahun;
                $query->where('Tanggal', '>=', sprintf('%04d-01-01', $y))
                    ->where('Tanggal', '<=', sprintf('%04d-12-31 23:59:59', $y));
            } elseif ($bulan) {
                $m = str_pad((string) (int) $bulan, 2, '0', STR_PAD_LEFT);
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
        if ($isAdmin) {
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
        $topCustomerProfit = $isAdmin ? (float) ($topCustomerRow?->total_keuntungan ?? 0) : null;

        $detailColumns = ['id', 'Tanggal', 'KODE_PRODUK', 'AMMOUNT', 'HARGA_JUAL', 'TRX', 'TYPE_MITRA'];
        if ($user->can('view-margin')) {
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

        $dropdown['NAMA_CUSTOMER'] = SalesRecord::forUser($user)
            ->select('NAMA_CUSTOMER')->distinct()->orderBy('NAMA_CUSTOMER')->pluck('NAMA_CUSTOMER', 'NAMA_CUSTOMER');

        $yearExpr = SalesRecord::dateYearSqlExpr('Tanggal');
        $tahunTersedia = SalesRecord::forUser($user)
            ->selectRaw("DISTINCT {$yearExpr} as tahun")
            ->whereRaw("LENGTH(Tanggal) >= 4")
            ->orderByDesc('tahun')
            ->pluck('tahun')
            ->filter(fn ($y) => ctype_digit((string) $y))
            ->values();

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
        ];

        if ($isAdmin) {
            return view('sales.diagram', array_merge($data, $this->chartsAdmin($baseQuery)));
        }

        return view('sales.diagram', array_merge($data, $this->chartsKaryawan($baseQuery)));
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
