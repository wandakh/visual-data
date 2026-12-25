<?php

namespace App\Http\Controllers;

use App\Exports\DatabaseExport;
use App\Exports\DatabaseSummaryExport;
use App\Imports\DatabaseImport;
use App\Jobs\ProcessSalesImportJob;
use App\Models\ActivityLog;
use App\Models\ImportJob;
use App\Models\SalesRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class ExcelController extends Controller
{
    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'excel_file' => 'required|mimes:xlsx,xls,csv|max:102400',
            'run_in_background' => 'nullable|boolean',
            'allow_duplicate' => 'nullable|boolean',
        ]);

        $user = Auth::user();

        if (! $user->hasValidOrgScope()) {
            return redirect()->route('database')->with('error', 'Akun kamu belum memiliki cabang (ORG_CODE), tidak bisa mengimport data. Hubungi Admin.');
        }

        $uploadedFile = $request->file('excel_file');
        $orgCode = $user->scopedOrgCode();
        $enforceOrgScope = ! $user->isAdmin();
        $fileHash = hash_file('sha256', $uploadedFile->getRealPath());

        if (! $request->boolean('allow_duplicate') && ImportJob::hasCompletedDuplicate($fileHash, $orgCode, $enforceOrgScope)) {
            return redirect()->route('database')->with('error', 'File Excel yang identik sudah pernah berhasil diimport sebelumnya. Centang "Izinkan import file duplikat" jika memang ingin mengimpor ulang.');
        }

        if ($request->boolean('run_in_background')) {
            $extension = $uploadedFile->extension() ?: 'xlsx';
            $storedPath = Storage::disk('local')->putFileAs(
                'imports',
                $uploadedFile,
                'import_'.$user->id.'_'.Str::random(12).'.'.strtolower($extension)
            );

            $importJob = ImportJob::create([
                'user_id' => $user->id,
                'original_filename' => $uploadedFile->getClientOriginalName(),
                'stored_path' => $storedPath,
                'file_hash' => $fileHash,
                'org_code' => $orgCode,
                'enforce_org_scope' => $enforceOrgScope,
                'status' => ImportJob::STATUS_PENDING,
                'message' => 'Menunggu antrean worker...',
            ]);

            ProcessSalesImportJob::dispatch($importJob->id);

            return redirect()->route('database')->with('success', "File \"{$importJob->original_filename}\" masuk antrean import background. Statusnya otomatis diperbarui di Dashboard.");
        }

        $importJob = ImportJob::create([
            'user_id' => $user->id,
            'original_filename' => $uploadedFile->getClientOriginalName(),
            'file_hash' => $fileHash,
            'org_code' => $orgCode,
            'enforce_org_scope' => $enforceOrgScope,
            'status' => ImportJob::STATUS_PROCESSING,
            'started_at' => now(),
        ]);

        try {
            $import = new DatabaseImport(
                $orgCode,
                enforceOrgScope: $enforceOrgScope,
                allowSensitiveColumns: $user->can('view-margin'),
            );
            Excel::import($import, $uploadedFile);

            if ($import->imported === 0) {
                $pesanGagal = 'Import selesai tapi 0 baris berhasil masuk. ';
                $pesanGagal .= $import->ditolakOrgCode > 0
                    ? "Semua {$import->ditolakOrgCode} baris ditolak karena ORG_CODE-nya bukan cabang kamu ({$orgCode})."
                    : 'Kemungkinan besar nama kolom header di baris pertama file Excel kamu beda dengan yang sistem kenali (Tanggal, ORG_CODE, NAMA_CUSTOMER, dst).';

                $importJob->update([
                    'status' => ImportJob::STATUS_FAILED,
                    'skipped_rows' => $import->dilewati,
                    'rejected_rows' => $import->ditolakOrgCode,
                    'message' => $pesanGagal,
                    'finished_at' => now(),
                ]);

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

            $importJob->update([
                'status' => ImportJob::STATUS_COMPLETED,
                'imported_rows' => $import->imported,
                'skipped_rows' => $import->dilewati,
                'rejected_rows' => $import->ditolakOrgCode,
                'message' => $pesan,
                'finished_at' => now(),
            ]);

            ActivityLog::record('imported', null, Auth::id(), $pesan);

            return redirect()->route('database')->with('success', $pesan);
        } catch (\Throwable $e) {
            Log::error('Excel import failed', [
                'user_id' => Auth::id(),
                'import_job_id' => $importJob->id,
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);

            $importJob->update([
                'status' => ImportJob::STATUS_FAILED,
                'message' => 'Gagal mengimport data. Pastikan format file Excel sesuai lalu coba lagi.',
                'finished_at' => now(),
            ]);

            return redirect()->route('database')->with('error', 'Gagal mengimport data. Pastikan format file Excel sesuai lalu coba lagi.');
        }
    }

    public function latestImportStatus(): JsonResponse
    {
        $job = ImportJob::where('user_id', Auth::id())
            ->latest('id')
            ->first();

        if (! $job) {
            return response()->json(['job' => null]);
        }

        return response()->json([
            'job' => [
                'id' => $job->id,
                'filename' => $job->original_filename,
                'status' => $job->status,
                'imported_rows' => $job->imported_rows,
                'skipped_rows' => $job->skipped_rows,
                'rejected_rows' => $job->rejected_rows,
                'message' => $job->message,
                'finished_at' => $job->finished_at?->format('H:i:s'),
            ],
        ]);
    }

    public function export(Request $request)
    {
        $exportType = $request->input('export_type') ?: 'semua';

        if (! in_array($exportType, ['semua', 'summary'], true)) {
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
                $filename = 'summary_'.date('Y-m-d').'.xlsx';
                $export = new DatabaseSummaryExport($baseQuery, $includeSensitive);
            } else {
                $firstCustomer = $filters['customer_name']
                    ? (string) (clone $baseQuery)->value('NAMA_CUSTOMER')
                    : null;
                $customerSlug = $firstCustomer
                    ? Str::slug($firstCustomer, '_')
                    : 'semua_data';
                $customerSlug = $customerSlug !== '' ? Str::limit($customerSlug, 60, '') : 'data';
                $filename = "{$customerSlug}_{$exportType}_".date('Y-m-d').'.xlsx';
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
