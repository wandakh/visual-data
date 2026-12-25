<?php

namespace App\Http\Controllers;

use App\Exports\DatabaseExport;
use App\Exports\DatabaseSummaryExport;
use App\Imports\DatabaseImport;
use App\Models\ActivityLog;
use App\Models\SalesRecord;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class ExcelController extends Controller
{
    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'excel_file' => 'required|mimes:xlsx,xls,csv|max:102400',
        ]);

        $user = Auth::user();

        if (!$user->hasValidOrgScope()) {
            return redirect()->route('database')->with('error', 'Akun kamu belum memiliki cabang (ORG_CODE), tidak bisa mengimport data. Hubungi Admin.');
        }

        $orgCode = $user->scopedOrgCode();

        try {
            $import = new DatabaseImport($orgCode, enforceOrgScope: !$user->isAdmin());
            Excel::import($import, $request->file('excel_file'));

            if ($import->imported === 0) {
                $pesanGagal = 'Import selesai tapi 0 baris berhasil masuk. ';
                $pesanGagal .= $import->ditolakOrgCode > 0
                    ? "Semua {$import->ditolakOrgCode} baris ditolak karena ORG_CODE-nya bukan cabang kamu ({$orgCode})."
                    : 'Kemungkinan besar nama kolom header di baris pertama file Excel kamu beda dengan yang sistem kenali (Tanggal, ORG_CODE, NAMA_CUSTOMER, dst).';

                return redirect()->route('database')->with('error', $pesanGagal);
            }

            $pesan = "{$import->imported} baris data berhasil diimport";
            if ($import->dilewati > 0) {
                $pesan .= ", {$import->dilewati} baris dilewati (kosong/header gak dikenali)";
            }
            if ($import->ditolakOrgCode > 0) {
                $pesan .= ", {$import->ditolakOrgCode} baris ditolak (ORG_CODE bukan cabang kamu)";
            }
            if ($import->tanggalTerawal && $import->tanggalTerakhir) {
                $pesan .= ". Rentang tanggal: {$import->tanggalTerawal} s/d {$import->tanggalTerakhir}";
            }

            ActivityLog::record('imported', null, Auth::id(), $pesan);

            return redirect()->route('database')->with('success', $pesan);
        } catch (\Throwable $e) {
            Log::error('Excel import failed', [
                'user_id' => Auth::id(),
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);

            return redirect()->route('database')->with('error', 'Gagal mengimport data. Pastikan format file Excel sesuai lalu coba lagi.');
        }
    }

    public function export(Request $request)
    {
        $exportType = $request->input('export_type') ?: 'semua';

        if (!in_array($exportType, ['semua', 'summary'], true)) {
            return redirect()->route('database')->with('error', 'Tipe export tidak valid. Pilih "Semua Kolom" atau "Summary".');
        }

        $user = Auth::user();

        $filters = [
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
            'customer_name' => $request->input('filter_export') ?: $request->input('customer_name'),
            'search' => $request->input('search'),
            'show_all' => $request->boolean('show_all'),
        ];

        $baseQuery = SalesRecord::applyFilters(SalesRecord::forUser($user), $filters, useCreatedAtDefault: true);
        $totalRows = (clone $baseQuery)->count();

        if ($totalRows === 0) {
            return redirect()->back()->with('error', 'Gagal melakukan ekspor: data tidak ditemukan (sesuai filter yang lagi aktif)');
        }

        $includeSensitive = $user->can('view-margin');

        try {
            if ($exportType === 'summary') {
                $filename = 'summary_' . date('Y-m-d') . '.xlsx';
                $export = new DatabaseSummaryExport($baseQuery, $includeSensitive);
            } else {
                $firstCustomer = $filters['customer_name']
                    ? (string) (clone $baseQuery)->value('NAMA_CUSTOMER')
                    : null;
                $customerSlug = $firstCustomer
                    ? Str::slug($firstCustomer, '_')
                    : 'semua_data';
                $customerSlug = $customerSlug !== '' ? Str::limit($customerSlug, 60, '') : 'data';
                $filename = "{$customerSlug}_{$exportType}_" . date('Y-m-d') . '.xlsx';
                $export = new DatabaseExport((clone $baseQuery)->orderBy('id'), $includeSensitive);
            }

            $keterangan = $filters['customer_name']
                ? "Export data customer \"{$filters['customer_name']}\" ({$exportType}), {$totalRows} baris"
                : "Export semua data ({$exportType}), {$totalRows} baris";
            // Diperbaiki: export sekarang tercatat di Log Data (satu tempat
            // sama import), bukan lagi di Log Login & Export.
            ActivityLog::record('exported', null, Auth::id(), $keterangan);

            return Excel::download($export, $filename);
        } catch (\Throwable $e) {
            Log::error('Excel export failed', [
                'user_id' => Auth::id(),
                'export_type' => $exportType,
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);

            return redirect()->back()->with('error', 'Gagal melakukan ekspor data. Silakan coba lagi atau hubungi Admin.');
        }
    }
}
