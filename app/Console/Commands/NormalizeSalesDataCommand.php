<?php

namespace App\Console\Commands;

use App\Models\SalesRecord;
use Illuminate\Console\Command;

/**
 * Audit dan normalisasi aman kolom Tanggal & angka (masih bertipe string di
 * skema legacy `databases`) tanpa mengubah DDL secara destruktif. Jalankan
 * default (dry-run) dulu untuk melihat baris kotor, lalu `--apply` untuk
 * menormalisasi sebelum migrasi tipe kolom.
 */
class NormalizeSalesDataCommand extends Command
{
    protected $signature = 'sales:normalize-data {--apply : Terapkan perubahan ke database (default hanya dry-run audit)}';

    protected $description = 'Audit dan normalisasi format Tanggal (YYYY-MM-DD) serta kolom numerik pada tabel databases';

    private const NUMERIC_COLUMNS = [
        'AMMOUNT', 'HARGA_JUAL', 'TRX', 'AMMOUNT_FIX', 'REV_INPPN', 'PAJAK',
        'REV_EXPPN', 'HPP', 'TOTAL_HPP_INPPN', 'TOTAL_HPP_EXPPN', 'Margin_INPPN', 'Margin_EXPPN',
    ];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $scanned = 0;
        $dirtyDates = 0;
        $dirtyNumbers = 0;
        $updatedRows = 0;

        SalesRecord::withTrashed()
            ->orderBy('id')
            ->chunkById(1000, function ($records) use ($apply, &$scanned, &$dirtyDates, &$dirtyNumbers, &$updatedRows) {
                foreach ($records as $record) {
                    $scanned++;
                    $changes = [];

                    $normalizedDate = $this->normalizeDate($record->Tanggal);
                    if ($normalizedDate !== null && $normalizedDate !== $record->Tanggal) {
                        $dirtyDates++;
                        $changes['Tanggal'] = $normalizedDate;
                    }

                    foreach (self::NUMERIC_COLUMNS as $col) {
                        $raw = (string) ($record->{$col} ?? '');
                        $normalized = $this->normalizeNumeric($raw);
                        if ($normalized !== $raw) {
                            $dirtyNumbers++;
                            $changes[$col] = $normalized;
                        }
                    }

                    if (! empty($changes)) {
                        $updatedRows++;
                        if ($apply) {
                            SalesRecord::withTrashed()
                                ->whereKey($record->id)
                                ->update($changes);
                        }
                    }
                }
            });

        $mode = $apply ? 'APPLY' : 'DRY-RUN';
        $this->info("[{$mode}] Dipindai: {$scanned} baris | Tanggal perlu normalisasi: {$dirtyDates} | Nilai angka perlu normalisasi: {$dirtyNumbers} | Total baris terdampak: {$updatedRows}");

        if (! $apply && $updatedRows > 0) {
            $this->comment('Jalankan ulang dengan --apply untuk menerapkan normalisasi.');
        }

        return self::SUCCESS;
    }

    private function normalizeDate(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $value = trim($raw);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }

        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $value, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = (int) $m[3];
            if ($mo >= 1 && $mo <= 12 && checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }

        return null;
    }

    private function normalizeNumeric(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '0';
        }

        // Hapus pemisah ribuan koma untuk format seperti "1,250,000.50"
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $trimmed)) {
            return str_replace(',', '', $trimmed);
        }

        return $trimmed;
    }
}
