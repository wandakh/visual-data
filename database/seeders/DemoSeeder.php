<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\SalesRecord;
use App\Models\User;
use App\Models\UserActivityLog;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Seeder data demo realistis untuk keperluan showcase / portfolio / uji coba lokal.
 *
 * Sengaja TIDAK dipanggil di DatabaseSeeder agar `php artisan db:seed` di produksi
 * dan automated test tetap bersih. Jalankan manual lewat:
 *   php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public const DEMO_MARKER = '[DEMO]';

    public function run(): void
    {
        $this->call(RoleSeeder::class);

        [$admin, $karyawanJkt, $karyawanBdg] = $this->seedDemoUsers();

        // Idempotent: jangan gandakan data transaksi demo kalau seeder dijalankan ulang.
        if (SalesRecord::withTrashed()->where('KET_PROD', 'like', self::DEMO_MARKER.'%')->exists()) {
            return;
        }

        $this->seedSalesRecords();
        $this->seedSampleLogs($admin, $karyawanJkt, $karyawanBdg);
    }

    /**
     * @return array{0: User, 1: User, 2: User}
     */
    private function seedDemoUsers(): array
    {
        $admin = User::withTrashed()->firstOrCreate(
            ['email' => 'admin@visualdata.test'],
            [
                'name' => 'Admin Demo',
                'password' => 'Password123',
                'org_code' => null,
            ],
        );
        if ($admin->trashed()) {
            $admin->restore();
        }
        $admin->syncRoles(['admin']);

        $karyawanJkt = User::withTrashed()->firstOrCreate(
            ['email' => 'karyawan.jkt@visualdata.test'],
            [
                'name' => 'Sinta Rahmawati (JKT)',
                'password' => 'Password123',
                'org_code' => 'JKT',
            ],
        );
        if ($karyawanJkt->trashed()) {
            $karyawanJkt->restore();
        }
        $karyawanJkt->syncRoles(['user']);

        $karyawanBdg = User::withTrashed()->firstOrCreate(
            ['email' => 'karyawan.bdg@visualdata.test'],
            [
                'name' => 'Budi Santoso (BDG)',
                'password' => 'Password123',
                'org_code' => 'BDG',
            ],
        );
        if ($karyawanBdg->trashed()) {
            $karyawanBdg->restore();
        }
        $karyawanBdg->syncRoles(['user']);

        return [$admin, $karyawanJkt, $karyawanBdg];
    }

    private function seedSalesRecords(): void
    {
        $now = now();
        $currentMonthStart = $now->copy()->startOfMonth();
        $prevMonthStart = $now->copy()->subMonthNoOverflow()->startOfMonth();
        $prevMonthDays = $prevMonthStart->daysInMonth;
        $currentMaxDay = max(1, (int) $now->day);

        $branches = [
            'JKT' => [
                'PT Nusantara Digital Jaya',
                'PT Telkomindo Pratama',
                'CV Mitra Selular Abadi',
                'PT Graha Koneksi Utama',
                'PT Sentosa Mandiri Corp',
            ],
            'BDG' => [
                'CV Karya Cipta Telekom',
                'PT Parahyangan Net Solusi',
                'CV Sinar Harapan Tech',
                'PT Bandung Distribusi Prima',
            ],
            'SBY' => [
                'PT Jawa Timur Koneksi',
                'CV Surya Digital Nusantara',
                'PT Mega Distribusi Prima',
            ],
            'MDN' => [
                'PT Sumatera Telecom Mandiri',
                'CV Andalus Digital Jaya',
                'PT Deli Prima Selular',
            ],
        ];

        $products = [
            ['code' => 'PRD-101', 'type' => 'Pulsa', 'bucket' => 'BUCKET-REGULER', 'mitra' => 'AD', 'bisnis' => 'B2B', 'base' => 450000],
            ['code' => 'PRD-202', 'type' => 'Data', 'bucket' => 'BUCKET-REGULER', 'mitra' => 'RS', 'bisnis' => 'B2B', 'base' => 780000],
            ['code' => 'PRD-303', 'type' => 'Voucher', 'bucket' => 'BUCKET-PROMO', 'mitra' => 'MD', 'bisnis' => 'B2C', 'base' => 320000],
            ['code' => 'PRD-404', 'type' => 'Data', 'bucket' => 'BUCKET-ENTERPRISE', 'mitra' => 'AD', 'bisnis' => 'B2B', 'base' => 1250000],
            ['code' => 'PRD-505', 'type' => 'Bundling', 'bucket' => 'BUCKET-PROMO', 'mitra' => 'RS', 'bisnis' => 'B2C', 'base' => 640000],
        ];

        $branchKeys = array_keys($branches);
        $rows = [];

        // 1) Bulan lalu: 110 transaksi normal (dasar pembanding MoM).
        for ($i = 0; $i < 110; $i++) {
            $org = $branchKeys[$i % count($branchKeys)];
            $customers = $branches[$org];
            $customer = $customers[$i % count($customers)];
            $product = $products[$i % count($products)];
            $day = ($i % $prevMonthDays) + 1;
            $date = $prevMonthStart->copy()->day($day);

            $multiplier = 1 + (($i % 5) * 0.14);
            $hargaJual = (int) round($product['base'] * $multiplier);
            $hppRatio = 0.72 + (($i % 4) * 0.03);

            $rows[] = $this->buildRow(
                date: $date,
                org: $org,
                customer: $customer,
                product: $product,
                hargaJual: $hargaJual,
                hpp: (int) round($hargaJual * $hppRatio),
                amount: ($i % 12) + 2,
                trx: ($i % 4) + 1,
                note: self::DEMO_MARKER.' Transaksi reguler bulan lalu',
                createdAt: $date->copy()->setTime(9 + ($i % 8), ($i * 7) % 60),
            );
        }

        // 2) Bulan ini: 132 transaksi normal (sedikit lebih tinggi agar MoM positif realistis).
        for ($i = 0; $i < 132; $i++) {
            $org = $branchKeys[$i % count($branchKeys)];
            $customers = $branches[$org];
            $customer = $customers[$i % count($customers)];
            $product = $products[($i + 1) % count($products)];
            $day = ($i % $currentMaxDay) + 1;
            $date = $currentMonthStart->copy()->day($day);

            // 12 transaksi pertama dibuat tepat hari ini agar tampilan default Dashboard ("Data Hari Ini") langsung terisi.
            $createdAt = $i < 12
                ? $now->copy()->subMinutes(($i + 1) * 5)
                : $date->copy()->setTime(8 + ($i % 9), ($i * 11) % 60);

            if ($i < 12) {
                $date = $now->copy();
            }

            $multiplier = 1.08 + (($i % 5) * 0.15);
            $hargaJual = (int) round($product['base'] * $multiplier);
            $hppRatio = 0.70 + (($i % 4) * 0.03);

            $rows[] = $this->buildRow(
                date: $date,
                org: $org,
                customer: $customer,
                product: $product,
                hargaJual: $hargaJual,
                hpp: (int) round($hargaJual * $hppRatio),
                amount: ($i % 15) + 3,
                trx: ($i % 5) + 1,
                note: self::DEMO_MARKER.' Transaksi reguler bulan berjalan',
                createdAt: $createdAt,
            );
        }

        // 3) 6 anomali margin negatif di bulan berjalan (muncul di panel Deteksi Anomali Admin).
        $anomalies = [
            ['org' => 'JKT', 'customer' => 'PT Nusantara Digital Jaya', 'harga' => 420000, 'hpp' => 680000, 'note' => 'Diskon promo bundling melebihi batas HPP'],
            ['org' => 'BDG', 'customer' => 'CV Karya Cipta Telekom', 'harga' => 310000, 'hpp' => 495000, 'note' => 'Salah input harga jual di bawah HPP'],
            ['org' => 'SBY', 'customer' => 'PT Mega Distribusi Prima', 'harga' => 550000, 'hpp' => 760000, 'note' => 'Promo clearance voucher margin negatif'],
            ['org' => 'MDN', 'customer' => 'PT Sumatera Telecom Mandiri', 'harga' => 275000, 'hpp' => 390000, 'note' => 'Potongan harga mitra khusus belum dikoreksi'],
            ['org' => 'JKT', 'customer' => 'PT Telkomindo Pratama', 'harga' => 610000, 'hpp' => 740000, 'note' => 'Koreksi harga kontrak korporat'],
            ['org' => 'BDG', 'customer' => 'PT Parahyangan Net Solusi', 'harga' => 240000, 'hpp' => 315000, 'note' => 'Selisih harga paket data musiman'],
        ];

        foreach ($anomalies as $idx => $anomaly) {
            $day = min($currentMaxDay, ($idx % $currentMaxDay) + 1);
            $date = $currentMonthStart->copy()->day($day);
            $product = $products[$idx % count($products)];

            $rows[] = $this->buildRow(
                date: $date,
                org: $anomaly['org'],
                customer: $anomaly['customer'],
                product: $product,
                hargaJual: $anomaly['harga'],
                hpp: $anomaly['hpp'],
                amount: 10 + $idx,
                trx: 2,
                note: self::DEMO_MARKER.' '.$anomaly['note'],
                createdAt: $now->copy()->subHours($idx + 1),
            );
        }

        // 4) 3 data di Trash (soft deleted < 24 jam) agar halaman Data Terhapus & rekap alasan terisi.
        $trashSamples = [
            ['org' => 'JKT', 'reason' => 'salah_ketik', 'note' => 'Nominal harga salah ketik'],
            ['org' => 'BDG', 'reason' => 'data_duplikat', 'note' => 'Baris ganda saat input manual'],
            ['org' => 'SBY', 'reason' => 'data_tidak_valid', 'note' => 'Kode produk belum terdaftar'],
        ];

        foreach ($trashSamples as $idx => $trash) {
            $product = $products[$idx];
            $rows[] = $this->buildRow(
                date: $now->copy(),
                org: $trash['org'],
                customer: $branches[$trash['org']][0],
                product: $product,
                hargaJual: 250000,
                hpp: 180000,
                amount: 4,
                trx: 1,
                note: self::DEMO_MARKER.' '.$trash['note'],
                createdAt: $now->copy()->subHours(3),
                deletedAt: $now->copy()->subMinutes(45 + ($idx * 15)),
                deletedReason: $trash['reason'],
            );
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            SalesRecord::insert($chunk);
        }
    }

    /**
     * @param  array{code: string, type: string, bucket: string, mitra: string, bisnis: string, base: int}  $product
     * @return array<string, mixed>
     */
    private function buildRow(
        Carbon $date,
        string $org,
        string $customer,
        array $product,
        int $hargaJual,
        int $hpp,
        int $amount,
        int $trx,
        string $note,
        Carbon $createdAt,
        ?Carbon $deletedAt = null,
        ?string $deletedReason = null,
    ): array {
        $pajak = (int) round($hargaJual * 0.11);
        $revExPpn = $hargaJual - $pajak;
        $totalHppInPpn = (int) round($hpp * 1.11);
        $marginInPpn = $hargaJual - $totalHppInPpn;
        $marginExPpn = $revExPpn - $hpp;

        return [
            'Tanggal' => $date->format('Y-m-d'),
            'ORG_CODE' => $org,
            'NAMA_CUSTOMER' => $customer,
            'KODE_PRODUK' => $product['code'],
            'AMMOUNT' => (string) $amount,
            'HARGA_JUAL' => (string) $hargaJual,
            'TRX' => (string) $trx,
            'TYPE_MITRA' => $product['mitra'],
            'AMMOUNT_FIX' => (string) $amount,
            'PRODUK_FIX' => $product['code'],
            'BUCKET_NAME' => $product['bucket'],
            'Type_Produk' => $product['type'],
            'TYPE_BISNIS' => $product['bisnis'],
            'REV_INPPN' => (string) $hargaJual,
            'PAJAK' => (string) $pajak,
            'REV_EXPPN' => (string) $revExPpn,
            'HPP' => (string) $hpp,
            'TOTAL_HPP_INPPN' => (string) $totalHppInPpn,
            'TOTAL_HPP_EXPPN' => (string) $hpp,
            'Margin_INPPN' => (string) $marginInPpn,
            'Margin_EXPPN' => (string) $marginExPpn,
            'Hari' => $date->format('l'),
            'Bulan' => $date->format('F'),
            'KET_PROD' => $note,
            'deleted_reason' => $deletedReason,
            'deleted_at' => $deletedAt,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ];
    }

    private function seedSampleLogs(User $admin, User $karyawanJkt, User $karyawanBdg): void
    {
        if (ActivityLog::where('description', 'like', self::DEMO_MARKER.'%')->doesntExist()) {
            ActivityLog::record('imported', null, $admin->id, self::DEMO_MARKER.' Import demo 248 baris data transaksi multi-cabang (JKT, BDG, SBY, MDN).');
            ActivityLog::record('created', null, $karyawanJkt->id, self::DEMO_MARKER.' Tambah transaksi cabang JKT untuk PT Nusantara Digital Jaya.');
            ActivityLog::record('exported', null, $karyawanBdg->id, self::DEMO_MARKER.' Export ringkasan penjualan cabang BDG (bulan berjalan).');
        }

        if (UserActivityLog::where('description', 'like', self::DEMO_MARKER.'%')->doesntExist()) {
            UserActivityLog::record('login', $admin->id, self::DEMO_MARKER.' Login demo Admin.');
            UserActivityLog::record('login', $karyawanJkt->id, self::DEMO_MARKER.' Login demo Karyawan cabang JKT.');
            UserActivityLog::record('login', $karyawanBdg->id, self::DEMO_MARKER.' Login demo Karyawan cabang BDG.');
        }
    }
}
