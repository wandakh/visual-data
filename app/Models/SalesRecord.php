<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Sebelumnya: App\Models\Database (nama model yang membingungkan, mirip nama
 * konsep bawaan PHP/Laravel). Sekarang jadi SalesRecord, tabel tetap `databases`
 * supaya kompatibel dengan data lama.
 *
 * Sekarang pakai SoftDeletes: hapus data gak lagi permanen, cuma ditandain
 * deleted_at, bisa dipulihin lewat halaman "Data Terhapus".
 */
class SalesRecord extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'databases';

    public const ALASAN_HAPUS = [
        'salah_ketik' => 'Salah ketik/input',
        'data_duplikat' => 'Data duplikat',
        'data_tidak_valid' => 'Data tidak valid',
        'lainnya' => 'Lainnya',
    ];

    public const SENSITIVE_FINANCIAL_COLUMNS = [
        'HPP',
        'TOTAL_HPP_INPPN',
        'TOTAL_HPP_EXPPN',
        'Margin_INPPN',
        'Margin_EXPPN',
    ];

    protected $fillable = [
        'Tanggal', 'ORG_CODE', 'NAMA_CUSTOMER', 'KODE_PRODUK', 'AMMOUNT', 'HARGA_JUAL',
        'TRX', 'TYPE_MITRA', 'AMMOUNT_FIX', 'PRODUK_FIX', 'BUCKET_NAME', 'Type_Produk',
        'TYPE_BISNIS', 'REV_INPPN', 'PAJAK', 'REV_EXPPN', 'HPP', 'TOTAL_HPP_INPPN',
        'TOTAL_HPP_EXPPN', 'Margin_INPPN', 'Margin_EXPPN', 'Hari', 'Bulan', 'KET_PROD',
    ];

    /**
     * Karyawan cuma boleh lihat data ORG_CODE-nya sendiri (fail-closed: kalau
     * non-admin belum punya org_code, hasilnya 0 baris, bukan semua cabang).
     * Admin gak kefilter sama sekali — akses global.
     */
    public function scopeForUser($query, User $user)
    {
        if ($user->isAdmin()) {
            return $query;
        }

        if (blank($user->org_code)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('ORG_CODE', $user->org_code);
    }

    /**
     * Filter dipakai bareng-bareng oleh Dashboard (tampilan) dan Export
     * Excel, supaya export SELALU ikut apa yang lagi difilter di layar
     * (sebelumnya export punya filter sendiri yang gak nyambung).
     */
    public static function applyFilters($query, array $filters, bool $useCreatedAtDefault = false)
    {
        $adaFilterTanggalEksplisit = !empty($filters['start_date']) || !empty($filters['end_date']);

        if ($useCreatedAtDefault && empty($filters['show_all']) && !$adaFilterTanggalEksplisit) {
            $query->whereDate('created_at', today());
        } else {
            if (!empty($filters['start_date'])) {
                $query->whereDate('Tanggal', '>=', $filters['start_date']);
            }
            if (!empty($filters['end_date'])) {
                $query->whereDate('Tanggal', '<=', $filters['end_date']);
            }
        }

        if (!empty($filters['customer_name'])) {
            $query->where('NAMA_CUSTOMER', 'LIKE', '%' . $filters['customer_name'] . '%');
        }

        if (!empty($filters['search'])) {
            $query->where(function ($q) use ($filters) {
                $q->where('NAMA_CUSTOMER', 'LIKE', '%' . $filters['search'] . '%')
                    ->orWhere('KODE_PRODUK', 'LIKE', '%' . $filters['search'] . '%');
            });
        }

        return $query;
    }

    /**
     * Kolom yang dropdown pilihannya diambil dari nilai unik yang sudah ada.
     * Otomatis di-scope ke ORG_CODE user (fail-closed) dan menyembunyikan
     * kolom HPP & Margin untuk user tanpa permission view-margin.
     */
    public static function dropdownOptions(User $user): array
    {
        $columns = [
            'ORG_CODE', 'NAMA_CUSTOMER', 'KODE_PRODUK', 'AMMOUNT', 'HARGA_JUAL', 'TRX',
            'TYPE_MITRA', 'AMMOUNT_FIX', 'PRODUK_FIX', 'BUCKET_NAME', 'Type_Produk',
            'TYPE_BISNIS', 'REV_INPPN', 'PAJAK', 'REV_EXPPN', 'HPP', 'TOTAL_HPP_INPPN',
            'TOTAL_HPP_EXPPN', 'Margin_INPPN', 'Margin_EXPPN', 'Hari', 'Bulan', 'KET_PROD',
        ];

        if (!$user->can('view-margin')) {
            $columns = array_values(array_diff($columns, self::SENSITIVE_FINANCIAL_COLUMNS));
        }

        $options = [];
        foreach ($columns as $column) {
            $options[$column] = static::query()
                ->forUser($user)
                ->select($column)->distinct()->pluck($column, $column);
        }

        return $options;
    }

    /**
     * Sama seperti dropdownOptions(), tapi dipersempit cuma buat customer
     * tertentu — soalnya tiap perusahaan biasanya punya kode/pola isian
     * sendiri (ORG_CODE, KODE_PRODUK, dst beda-beda per customer).
     */
    public static function dropdownOptionsForCustomer(string $customerName, User $user): array
    {
        $columns = [
            'ORG_CODE', 'KODE_PRODUK', 'AMMOUNT', 'HARGA_JUAL', 'TRX',
            'TYPE_MITRA', 'AMMOUNT_FIX', 'PRODUK_FIX', 'BUCKET_NAME', 'Type_Produk',
            'TYPE_BISNIS', 'REV_INPPN', 'PAJAK', 'REV_EXPPN', 'HPP', 'TOTAL_HPP_INPPN',
            'TOTAL_HPP_EXPPN', 'Margin_INPPN', 'Margin_EXPPN', 'Hari', 'Bulan', 'KET_PROD',
        ];

        if (!$user->can('view-margin')) {
            $columns = array_values(array_diff($columns, self::SENSITIVE_FINANCIAL_COLUMNS));
        }

        $options = [];
        foreach ($columns as $column) {
            $options[$column] = static::query()
                ->forUser($user)
                ->where('NAMA_CUSTOMER', $customerName)
                ->select($column)->distinct()->pluck($column)->values();
        }

        return $options;
    }
}
