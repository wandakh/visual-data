<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Sebelumnya: App\Models\Database (nama model yang membingungkan, mirip nama
 * konsep bawaan PHP/Laravel). Sekarang jadi SalesRecord, tabel tetap `databases`
 * supaya kompatibel dengan data lama.
 *
 * Sekarang pakai SoftDeletes + Prunable: hapus data gak lagi permanen, cuma
 * ditandain deleted_at, bisa dipulihin dalam 24 jam lewat halaman "Data Terhapus",
 * lalu dibersihkan otomatis lewat `model:prune` (dan fallback transaction-safe).
 */
class SalesRecord extends Model
{
    use HasFactory, Prunable, SoftDeletes;

    protected $table = 'databases';

    public function prunable(): Builder
    {
        return static::onlyTrashed()->where('deleted_at', '<', now()->subDay());
    }

    protected function pruning(): void
    {
        ActivityLog::record(
            'deleted',
            $this->id,
            null,
            "Data #{$this->id} (customer: {$this->NAMA_CUSTOMER}) dihapus permanen otomatis setelah 24 jam di trash"
        );
    }

    /**
     * Fallback purge bebas race-condition & N+1 (menghapus tepat ID yang
     * dicatat ke ActivityLog dalam 1 transaksi DB).
     */
    public static function purgeExpiredTrash(): int
    {
        return DB::transaction(function () {
            $expired = static::onlyTrashed()
                ->where('deleted_at', '<', now()->subDay())
                ->get(['id', 'NAMA_CUSTOMER']);

            if ($expired->isEmpty()) {
                return 0;
            }

            $now = now();
            ActivityLog::insert($expired->map(fn ($item) => [
                'user_id' => null,
                'action' => 'deleted',
                'subject_id' => $item->id,
                'description' => "Data #{$item->id} (customer: {$item->NAMA_CUSTOMER}) dihapus permanen otomatis setelah 24 jam di trash",
                'created_at' => $now,
            ])->all());

            return static::onlyTrashed()
                ->whereIn('id', $expired->pluck('id'))
                ->forceDelete();
        });
    }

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
     * Ekspresi SQL aman untuk casting kolom angka yang masih bertipe string,
     * kompatibel dengan MySQL/MariaDB strict mode maupun SQLite (testing).
     */
    public static function numericSqlExpr(string $column): string
    {
        $driver = static::query()->getConnection()->getDriverName();
        $castType = $driver === 'sqlite' ? 'REAL' : 'DECIMAL(20, 2)';

        return "CAST(COALESCE(NULLIF(TRIM({$column}), ''), '0') AS {$castType})";
    }

    /**
     * Ekspresi SQL portabel untuk mengambil prefix tanggal ('YYYY-MM-DD') atau
     * tahun ('YYYY') dari kolom Tanggal (string) di MySQL maupun SQLite.
     */
    public static function dateDaySqlExpr(string $column = 'Tanggal'): string
    {
        return "SUBSTR({$column}, 1, 10)";
    }

    public static function dateYearSqlExpr(string $column = 'Tanggal'): string
    {
        return "SUBSTR({$column}, 1, 4)";
    }

    /**
     * Filter dipakai bareng-bareng oleh Dashboard (tampilan) dan Export
     * Excel, supaya export SELALU ikut apa yang lagi difilter di layar
     * (sebelumnya export punya filter sendiri yang gak nyambung).
     *
     * Menggunakan range predicate (bukan whereDate / DATE()) supaya B-tree
     * index pada created_at & Tanggal tetap terpakai di skala 200k+ baris.
     */
    public static function applyFilters($query, array $filters, bool $useCreatedAtDefault = false)
    {
        $adaFilterTanggalEksplisit = ! empty($filters['start_date']) || ! empty($filters['end_date']);

        if ($useCreatedAtDefault && empty($filters['show_all']) && ! $adaFilterTanggalEksplisit) {
            $query->whereBetween('created_at', [today()->startOfDay(), today()->endOfDay()]);
        } else {
            if (! empty($filters['start_date'])) {
                $query->where('Tanggal', '>=', $filters['start_date']);
            }
            if (! empty($filters['end_date'])) {
                $query->where('Tanggal', '<=', $filters['end_date'].' 23:59:59');
            }
        }

        if (! empty($filters['customer_name'])) {
            $query->where('NAMA_CUSTOMER', 'LIKE', '%'.$filters['customer_name'].'%');
        }

        if (! empty($filters['search'])) {
            $query->where(function ($q) use ($filters) {
                $q->where('NAMA_CUSTOMER', 'LIKE', '%'.$filters['search'].'%')
                    ->orWhere('KODE_PRODUK', 'LIKE', '%'.$filters['search'].'%');
            });
        }

        return $query;
    }

    public static function bustDropdownCache(): void
    {
        Cache::add('sales_dropdown_version', 1);
        Cache::increment('sales_dropdown_version');
    }

    protected static function booted(): void
    {
        $bustCache = static fn () => static::bustDropdownCache();

        static::created($bustCache);
        static::updated($bustCache);
        static::deleted($bustCache);
        static::restored($bustCache);
    }

    /**
     * Daftar nama customer unik untuk filter Dashboard & Analitik, di-scope ke
     * cabang user (fail-closed) dan di-cache singkat dengan invalidasi otomatis.
     */
    public static function customerOptions(User $user): Collection
    {
        if (! $user->hasValidOrgScope()) {
            return collect();
        }

        $version = Cache::get('sales_dropdown_version', 1);
        $scopeKey = $user->isAdmin() ? 'admin' : ('org_'.$user->org_code);
        $cacheKey = "sales_customers:v{$version}:{$scopeKey}";

        return Cache::remember($cacheKey, now()->addMinutes(5), function () use ($user) {
            return static::forUser($user)
                ->whereNotNull('NAMA_CUSTOMER')
                ->where('NAMA_CUSTOMER', '!=', '')
                ->select('NAMA_CUSTOMER')
                ->distinct()
                ->orderBy('NAMA_CUSTOMER')
                ->pluck('NAMA_CUSTOMER', 'NAMA_CUSTOMER');
        });
    }

    /**
     * Kolom yang dropdown pilihannya diambil dari nilai unik yang sudah ada.
     * Otomatis di-scope ke ORG_CODE user (fail-closed), menyembunyikan kolom
     * HPP & Margin untuk user tanpa view-margin, dibatasi max 100 opsi per kolom,
     * dan di-cache singkat (otomatis invalidasi saat data berubah).
     */
    public static function dropdownOptions(User $user): array
    {
        $columns = [
            'ORG_CODE', 'NAMA_CUSTOMER', 'KODE_PRODUK', 'AMMOUNT', 'HARGA_JUAL', 'TRX',
            'TYPE_MITRA', 'AMMOUNT_FIX', 'PRODUK_FIX', 'BUCKET_NAME', 'Type_Produk',
            'TYPE_BISNIS', 'REV_INPPN', 'PAJAK', 'REV_EXPPN', 'HPP', 'TOTAL_HPP_INPPN',
            'TOTAL_HPP_EXPPN', 'Margin_INPPN', 'Margin_EXPPN', 'Hari', 'Bulan', 'KET_PROD',
        ];

        $canViewMargin = $user->can('view-margin');
        if (! $canViewMargin) {
            $columns = array_values(array_diff($columns, self::SENSITIVE_FINANCIAL_COLUMNS));
        }

        if (! $user->hasValidOrgScope()) {
            return array_fill_keys($columns, collect());
        }

        $version = Cache::get('sales_dropdown_version', 1);
        $scopeKey = $user->isAdmin() ? 'admin' : ('org_'.$user->org_code);
        $cacheKey = "sales_dropdown:v{$version}:{$scopeKey}:".($canViewMargin ? 'full' : 'nomargin');

        return Cache::remember($cacheKey, now()->addMinutes(5), function () use ($user, $columns) {
            $options = [];
            foreach ($columns as $column) {
                $options[$column] = static::query()
                    ->forUser($user)
                    ->whereNotNull($column)
                    ->where($column, '!=', '')
                    ->select($column)
                    ->distinct()
                    ->limit(100)
                    ->pluck($column, $column);
            }

            return $options;
        });
    }

    /**
     * Dipersempit cuma buat customer tertentu menggunakan 1 query terindeks
     * (menggantikan 22 query SELECT DISTINCT terpisah).
     */
    public static function dropdownOptionsForCustomer(string $customerName, User $user): array
    {
        $columns = [
            'ORG_CODE', 'KODE_PRODUK', 'AMMOUNT', 'HARGA_JUAL', 'TRX',
            'TYPE_MITRA', 'AMMOUNT_FIX', 'PRODUK_FIX', 'BUCKET_NAME', 'Type_Produk',
            'TYPE_BISNIS', 'REV_INPPN', 'PAJAK', 'REV_EXPPN', 'HPP', 'TOTAL_HPP_INPPN',
            'TOTAL_HPP_EXPPN', 'Margin_INPPN', 'Margin_EXPPN', 'Hari', 'Bulan', 'KET_PROD',
        ];

        if (! $user->can('view-margin')) {
            $columns = array_values(array_diff($columns, self::SENSITIVE_FINANCIAL_COLUMNS));
        }

        if (! $user->hasValidOrgScope()) {
            return array_fill_keys($columns, collect());
        }

        $rows = static::query()
            ->forUser($user)
            ->where('NAMA_CUSTOMER', $customerName)
            ->select($columns)
            ->latest('id')
            ->limit(200)
            ->get();

        $options = [];
        foreach ($columns as $column) {
            $options[$column] = $rows->pluck($column)
                ->filter(fn ($v) => $v !== null && $v !== '')
                ->unique()
                ->take(50)
                ->values();
        }

        return $options;
    }
}
