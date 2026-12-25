<?php

namespace App\Jobs;

use App\Imports\DatabaseImport;
use App\Models\ActivityLog;
use App\Models\ImportJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ProcessSalesImportJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public readonly int $importJobId) {}

    public function handle(): void
    {
        $jobRecord = ImportJob::find($this->importJobId);
        if (! $jobRecord || ! $jobRecord->stored_path) {
            return;
        }

        $jobRecord->update([
            'status' => ImportJob::STATUS_PROCESSING,
            'started_at' => now(),
        ]);

        try {
            $fullPath = Storage::disk('local')->path($jobRecord->stored_path);
            $import = new DatabaseImport(
                $jobRecord->org_code,
                enforceOrgScope: $jobRecord->enforce_org_scope,
                allowSensitiveColumns: (bool) $jobRecord->user?->can('view-margin'),
            );

            Excel::import($import, $fullPath);

            if ($import->imported === 0) {
                $pesanGagal = 'Import selesai tapi 0 baris berhasil masuk. ';
                $pesanGagal .= $import->ditolakOrgCode > 0
                    ? "Semua {$import->ditolakOrgCode} baris ditolak karena ORG_CODE-nya bukan cabang kamu ({$jobRecord->org_code})."
                    : 'Kemungkinan besar nama kolom header di baris pertama file Excel beda dengan yang sistem kenali.';

                $jobRecord->update([
                    'status' => ImportJob::STATUS_FAILED,
                    'imported_rows' => 0,
                    'skipped_rows' => $import->dilewati,
                    'rejected_rows' => $import->ditolakOrgCode,
                    'message' => $pesanGagal,
                    'finished_at' => now(),
                ]);

                return;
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

            ActivityLog::record('imported', null, $jobRecord->user_id, $pesan.' [background]');

            $jobRecord->update([
                'status' => ImportJob::STATUS_COMPLETED,
                'imported_rows' => $import->imported,
                'skipped_rows' => $import->dilewati,
                'rejected_rows' => $import->ditolakOrgCode,
                'message' => $pesan,
                'finished_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Background Excel import failed', [
                'import_job_id' => $jobRecord->id,
                'user_id' => $jobRecord->user_id,
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);

            $jobRecord->update([
                'status' => ImportJob::STATUS_FAILED,
                'message' => 'Gagal mengimport data. Pastikan format file Excel sesuai lalu coba lagi.',
                'finished_at' => now(),
            ]);
        } finally {
            if ($jobRecord->stored_path && Storage::disk('local')->exists($jobRecord->stored_path)) {
                Storage::disk('local')->delete($jobRecord->stored_path);
            }
        }
    }

    public function failed(\Throwable $exception): void
    {
        $jobRecord = ImportJob::find($this->importJobId);
        if (! $jobRecord) {
            return;
        }

        $jobRecord->update([
            'status' => ImportJob::STATUS_FAILED,
            'message' => 'Proses import background terhenti tak terduga. Silakan coba lagi.',
            'finished_at' => now(),
        ]);

        if ($jobRecord->stored_path && Storage::disk('local')->exists($jobRecord->stored_path)) {
            Storage::disk('local')->delete($jobRecord->stored_path);
        }
    }
}
