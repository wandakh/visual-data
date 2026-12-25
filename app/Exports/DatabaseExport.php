<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * Streaming export berbasis FromQuery + chunking (1000 baris per batch) agar
 * ekspor 200.000+ baris tidak kehabisan memori PHP. Kolom HPP & Margin tidak
 * ikut di-select maupun di-map jika $includeSensitive = false.
 */
class DatabaseExport implements FromQuery, WithCustomChunkSize, WithHeadings, WithMapping
{
    public function __construct(
        protected Builder $query,
        protected bool $includeSensitive = false,
    ) {
    }

    public function query(): Builder
    {
        return (clone $this->query)->select($this->selectedColumns());
    }

    public function chunkSize(): int
    {
        return 1000;
    }

    public function headings(): array
    {
        return $this->selectedColumns();
    }

    public function map($record): array
    {
        $row = array_map(
            fn (string $column) => $record->{$column},
            $this->selectedColumns()
        );

        return array_map(fn ($value) => $this->sanitizeCell($value), $row);
    }

    /**
     * @return list<string>
     */
    private function selectedColumns(): array
    {
        $columns = [
            'Tanggal', 'ORG_CODE', 'NAMA_CUSTOMER', 'KODE_PRODUK', 'AMMOUNT', 'HARGA_JUAL',
            'TRX', 'TYPE_MITRA', 'AMMOUNT_FIX', 'PRODUK_FIX', 'BUCKET_NAME', 'Type_Produk',
            'TYPE_BISNIS', 'REV_INPPN', 'PAJAK', 'REV_EXPPN',
        ];

        if ($this->includeSensitive) {
            array_push($columns, 'HPP', 'TOTAL_HPP_INPPN', 'TOTAL_HPP_EXPPN', 'Margin_INPPN', 'Margin_EXPPN');
        }

        array_push($columns, 'Hari', 'Bulan', 'KET_PROD');

        return $columns;
    }

    private function sanitizeCell(mixed $value): mixed
    {
        if (is_string($value) && !is_numeric($value) && preg_match('/^[\t\r]*[=+\-@]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }
}
