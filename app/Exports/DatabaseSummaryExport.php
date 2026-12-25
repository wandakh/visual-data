<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

/**
 * Beda dengan DatabaseExport (semua kolom mentah per baris transaksi),
 * export "Summary" ini isinya REKAP per customer: total transaksi, total
 * amount, total margin. Cocok buat laporan ringkas, bukan data mentah.
 */
class DatabaseSummaryExport implements FromCollection, WithHeadings
{
    public function __construct(
        protected Collection $data,
        protected bool $includeSensitive = false,
    ) {
    }

    public function collection(): Collection
    {
        return $this->data
            ->groupBy('NAMA_CUSTOMER')
            ->map(function (Collection $rows, string $customer) {
                $summary = [
                    'NAMA_CUSTOMER' => $this->sanitizeCell($customer),
                    'JUMLAH_TRANSAKSI' => $rows->count(),
                    'TOTAL_AMMOUNT' => $rows->sum(fn ($r) => (float) $r->AMMOUNT),
                    'TOTAL_HARGA_JUAL' => $rows->sum(fn ($r) => (float) $r->HARGA_JUAL),
                ];

                if ($this->includeSensitive) {
                    $summary['TOTAL_MARGIN_INPPN'] = $rows->sum(fn ($r) => (float) $r->Margin_INPPN);
                    $summary['TOTAL_MARGIN_EXPPN'] = $rows->sum(fn ($r) => (float) $r->Margin_EXPPN);
                }

                return $summary;
            })
            ->values();
    }

    public function headings(): array
    {
        $headings = [
            'Nama Customer', 'Jumlah Transaksi', 'Total Amount', 'Total Harga Jual',
        ];

        if ($this->includeSensitive) {
            array_push($headings, 'Total Margin In PPN', 'Total Margin Ex PPN');
        }

        return $headings;
    }

    private function sanitizeCell(mixed $value): mixed
    {
        if (is_string($value) && !is_numeric($value) && preg_match('/^[\t\r]*[=+\-@]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }
}
