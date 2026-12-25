<?php

namespace App\Imports;

use App\Models\SalesRecord;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Baca kolom berdasarkan NAMA header (bukan urutan posisi), jadi urutan
 * kolom di file Excel bebas asal nama headernya cocok/mirip.
 *
 * PENTING: implement WithChunkReading + WithBatchInserts. File data asli
 * ternyata bisa berisi ratusan ribu baris — tanpa ini, PHP bakal mencoba
 * muat semua baris ke memori sekaligus DAN nge-insert satu-satu ke database
 * (211.000 query terpisah), yang hampir pasti timeout/kehabisan memori
 * sebelum selesai. Dengan chunking, file dibaca sedikit-sedikit (per 1000
 * baris), dan dengan batch insert, ke database juga masuk 1000 baris
 * sekaligus per query, jauh lebih cepat & ringan.
 */
class DatabaseImport implements ToModel, WithBatchInserts, WithChunkReading, WithHeadingRow
{
    /** Berapa baris yang berhasil di-mapping & disimpan. */
    public int $imported = 0;

    /** Berapa baris yang dilewati (kosong / gak ada header yang cocok sama sekali). */
    public int $dilewati = 0;

    /** Berapa baris yang DITOLAK karena ORG_CODE-nya bukan milik Karyawan yang import. */
    public int $ditolakOrgCode = 0;

    /** Tanggal paling awal & paling akhir dari data yang diimport (buat log). */
    public ?string $tanggalTerawal = null;

    public ?string $tanggalTerakhir = null;

    /**
     * Kalau $enforceOrgScope aktif (Karyawan yang import), baris yang ORG_CODE-nya
     * BEDA dari $orgCodeWajib (atau $orgCodeWajib kosong — fail-closed) bakal
     * ditolak otomatis, supaya Karyawan gak bisa nyelundupin data ke cabang lain.
     */
    public function __construct(
        private readonly ?string $orgCodeWajib = null,
        private readonly bool $enforceOrgScope = false,
        private readonly bool $allowSensitiveColumns = true,
    ) {}

    private const ALIAS = [
        'Tanggal' => ['tanggal', 'tgl', 'date'],
        'ORG_CODE' => ['org_code', 'orgcode', 'kode_org'],
        'NAMA_CUSTOMER' => ['nama_customer', 'customer', 'nama_perusahaan', 'perusahaan'],
        'KODE_PRODUK' => ['kode_produk', 'kodeproduk', 'produk'],
        'AMMOUNT' => ['ammount', 'amount', 'jumlah', 'qty'],
        'HARGA_JUAL' => ['harga_jual', 'harga'],
        'TRX' => ['trx', 'transaksi'],
        'TYPE_MITRA' => ['type_mitra', 'tipe_mitra'],
        'AMMOUNT_FIX' => ['ammount_fix', 'amount_fix'],
        'PRODUK_FIX' => ['produk_fix'],
        'BUCKET_NAME' => ['bucket_name', 'bucket'],
        'Type_Produk' => ['type_produk', 'tipe_produk'],
        'TYPE_BISNIS' => ['type_bisnis', 'tipe_bisnis'],
        'REV_INPPN' => ['rev_inppn'],
        'PAJAK' => ['pajak', 'tax'],
        'REV_EXPPN' => ['rev_exppn'],
        'HPP' => ['hpp'],
        'TOTAL_HPP_INPPN' => ['total_hpp_inppn'],
        'TOTAL_HPP_EXPPN' => ['total_hpp_exppn'],
        'Margin_INPPN' => ['margin_inppn'],
        'Margin_EXPPN' => ['margin_exppn'],
        'Hari' => ['hari', 'day'],
        'Bulan' => ['bulan', 'month'],
        'KET_PROD' => ['ket_prod', 'keterangan_produk', 'keterangan'],
    ];

    public function model(array $row)
    {
        $tanggalMentah = $this->cari($row, self::ALIAS['Tanggal']);
        $namaCustomer = $this->cari($row, self::ALIAS['NAMA_CUSTOMER']);

        if (! $tanggalMentah && ! $namaCustomer) {
            $this->dilewati++;

            return null;
        }

        $orgCodeBaris = $this->cari($row, self::ALIAS['ORG_CODE']);

        if ($this->enforceOrgScope && (blank($this->orgCodeWajib) || $orgCodeBaris !== $this->orgCodeWajib)) {
            $this->ditolakOrgCode++;

            return null;
        }

        $this->imported++;

        $tanggal = $this->parseTanggal($tanggalMentah);

        if ($tanggal) {
            if (! $this->tanggalTerawal || $tanggal < $this->tanggalTerawal) {
                $this->tanggalTerawal = $tanggal;
            }
            if (! $this->tanggalTerakhir || $tanggal > $this->tanggalTerakhir) {
                $this->tanggalTerakhir = $tanggal;
            }
        }

        $data = [
            'Tanggal' => $tanggal,
            'NAMA_CUSTOMER' => $namaCustomer,
        ];

        foreach (self::ALIAS as $kolom => $aliasList) {
            if ($kolom === 'Tanggal' || $kolom === 'NAMA_CUSTOMER') {
                continue;
            }

            if (! $this->allowSensitiveColumns && in_array($kolom, SalesRecord::SENSITIVE_FINANCIAL_COLUMNS, true)) {
                $data[$kolom] = '0';

                continue;
            }

            $data[$kolom] = $this->cari($row, $aliasList) ?? '';
        }

        return new SalesRecord($data);
    }

    public function chunkSize(): int
    {
        return 1000;
    }

    public function batchSize(): int
    {
        return 1000;
    }

    private function parseTanggal(?string $mentah): ?string
    {
        if (! $mentah) {
            return null;
        }

        $mentah = trim($mentah);

        if (is_numeric($mentah)) {
            try {
                return Date::excelToDateTimeObject((float) $mentah)->format('Y-m-d');
            } catch (\Throwable) {
                return (string) $mentah;
            }
        }

        // Format ISO (YYYY-MM-DD atau YYYY-MM-DD HH:MM:SS)
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $mentah, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }

        // Format tanggal Indonesia: DD/MM/YYYY atau DD-MM-YYYY (diprioritaskan
        // di atas Carbon::parse yang default-nya menafsirkan MM/DD/YYYY).
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $mentah, $m)) {
            $first = (int) $m[1];
            $second = (int) $m[2];
            $year = (int) $m[3];

            if ($second >= 1 && $second <= 12 && checkdate($second, $first, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $second, $first);
            }

            if ($first >= 1 && $first <= 12 && checkdate($first, $second, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $first, $second);
            }
        }

        try {
            return Carbon::parse($mentah)->format('Y-m-d');
        } catch (\Throwable) {
            return $mentah;
        }
    }

    private function cari(array $row, array $kemungkinanNama): ?string
    {
        foreach ($kemungkinanNama as $nama) {
            if (array_key_exists($nama, $row) && $row[$nama] !== null && $row[$nama] !== '') {
                return (string) $row[$nama];
            }
        }

        return null;
    }
}
