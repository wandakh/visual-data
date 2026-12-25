<?php

namespace App\Jobs;

use App\Actions\ExecuteSalesImport;
use App\Models\ImportJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class ProcessSalesImportJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public readonly int $importJobId) {}

    public function handle(?ExecuteSalesImport $executeSalesImport = null): void
    {
        $executeSalesImport ??= app(ExecuteSalesImport::class);
        $jobRecord = ImportJob::find($this->importJobId);
        if (! $jobRecord || ! $jobRecord->stored_path) {
            return;
        }

        try {
            $fullPath = Storage::disk('local')->path($jobRecord->stored_path);

            $executeSalesImport->execute(
                $jobRecord,
                $fullPath,
                allowSensitiveColumns: (bool) $jobRecord->user?->can('view-margin'),
                isBackground: true,
            );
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
