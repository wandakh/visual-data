<?php

namespace App\Actions;

use App\Imports\DatabaseImport;
use App\Models\ActivityLog;
use App\Models\ImportJob;
use App\Models\SalesRecord;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Menjalankan import Excel SalesRecord secara terpadu (dipakai bersama oleh
 * jalur sinkron di ExcelController maupun background ProcessSalesImportJob).
 */
class ExecuteSalesImport
{
    /**
     * @param  string|UploadedFile  $source
     * @return array{ok: bool, message: string}
     */
    public function execute(
        ImportJob $importJob,
        mixed $source,
        bool $allowSensitiveColumns,
        bool $isBackground = false,
    ): array {
        $importJob->update([
            'status' => ImportJob::STATUS_PROCESSING,
            'started_at' => now(),
        ]);

        try {
            $import = new DatabaseImport(
                $importJob->org_code,
                enforceOrgScope: $importJob->enforce_org_scope,
                allowSensitiveColumns: $allowSensitiveColumns,
            );

            Excel::import($import, $source);

            if ($import->imported === 0) {
                $pesanGagal = 'Import selesai tapi 0 baris berhasil masuk. ';
                $pesanGagal .= $import->ditolakOrgCode > 0
                    ? "Semua {$import->ditolakOrgCode} baris ditolak karena ORG_CODE-nya bukan cabang kamu ({$importJob->org_code})."
                    : 'Kemungkinan besar nama kolom header di baris pertama file Excel kamu beda dengan yang sistem kenali (Tanggal, ORG_CODE, NAMA_CUSTOMER, dst).';

                $importJob->update([
                    'status' => ImportJob::STATUS_FAILED,
                    'imported_rows' => 0,
                    'skipped_rows' => $import->dilewati,
                    'rejected_rows' => $import->ditolakOrgCode,
                    'message' => $pesanGagal,
                    'finished_at' => now(),
                ]);

                return ['ok' => false, 'message' => $pesanGagal];
            }

            // Batch insert tidak memicu Eloquent model events, jadi cache dropdown
            // di-invalidate secara eksplisit agar filter & dropdown langsung segar.
            SalesRecord::bustDropdownCache();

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

            ActivityLog::record(
                'imported',
                null,
                $importJob->user_id,
                $isBackground ? $pesan.' [background]' : $pesan,
            );

            return ['ok' => true, 'message' => $pesan];
        } catch (\Throwable $e) {
            Log::error($isBackground ? 'Background Excel import failed' : 'Excel import failed', [
                'import_job_id' => $importJob->id,
                'user_id' => $importJob->user_id,
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);

            $errorMessage = 'Gagal mengimport data. Pastikan format file Excel sesuai lalu coba lagi.';

            $importJob->update([
                'status' => ImportJob::STATUS_FAILED,
                'message' => $errorMessage,
                'finished_at' => now(),
            ]);

            return ['ok' => false, 'message' => $errorMessage];
        }
    }
}
