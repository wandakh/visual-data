<?php

namespace App\Exports;

use App\Models\SalesRecord;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * Rekap agregat per customer langsung via SQL GROUP BY + FromQuery chunking
 * (tidak memuat ratusan ribu baris transaksi ke RAM PHP).
 */
class DatabaseSummaryExport implements FromQuery, WithCustomChunkSize, WithHeadings, WithMapping
{
    public function __construct(
        protected Builder $query,
        protected bool $includeSensitive = false,
    ) {
    }

    public function query(): Builder
    {
        $amountExpr = SalesRecord::numericSqlExpr('AMMOUNT');
        $hargaExpr = SalesRecord::numericSqlExpr('HARGA_JUAL');

        $select = "NAMA_CUSTOMER, COUNT(*) as jumlah_transaksi, COALESCE(SUM({$amountExpr}), 0) as total_ammount, COALESCE(SUM({$hargaExpr}), 0) as total_harga_jual";

        if ($this->includeSensitive) {
            $marginInExpr = SalesRecord::numericSqlExpr('Margin_INPPN');
            $marginExExpr = SalesRecord::numericSqlExpr('Margin_EXPPN');
            $select .= ", COALESCE(SUM({$marginInExpr}), 0) as total_margin_inppn, COALESCE(SUM({$marginExExpr}), 0) as total_margin_exppn";
        }

        return (clone $this->query)
            ->selectRaw($select)
            ->groupBy('NAMA_CUSTOMER')
            ->orderBy('NAMA_CUSTOMER');
    }

    public function chunkSize(): int
    {
        return 1000;
    }

    public function map($row): array
    {
        $mapped = [
            $this->sanitizeCell((string) $row->NAMA_CUSTOMER),
            (int) $row->jumlah_transaksi,
            (float) $row->total_ammount,
            (float) $row->total_harga_jual,
        ];

        if ($this->includeSensitive) {
            array_push(
                $mapped,
                (float) $row->total_margin_inppn,
                (float) $row->total_margin_exppn,
            );
        }

        return $mapped;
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
