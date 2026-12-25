<?php

namespace Tests\Feature;

use App\Models\SalesRecord;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_populates_realistic_multi_branch_data_and_is_idempotent(): void
    {
        $this->seed(DemoSeeder::class);

        $admin = User::where('email', 'admin@visualdata.test')->first();
        $karyawanJkt = User::where('email', 'karyawan.jkt@visualdata.test')->first();
        $karyawanBdg = User::where('email', 'karyawan.bdg@visualdata.test')->first();

        $this->assertNotNull($admin);
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertNotNull($karyawanJkt);
        $this->assertSame('JKT', $karyawanJkt->org_code);
        $this->assertNotNull($karyawanBdg);
        $this->assertSame('BDG', $karyawanBdg->org_code);

        $activeCount = SalesRecord::count();
        $trashCount = SalesRecord::onlyTrashed()->count();
        $negativeMarginCount = SalesRecord::query()
            ->whereRaw(SalesRecord::numericSqlExpr('Margin_INPPN').' < 0')
            ->count();

        $this->assertGreaterThanOrEqual(240, $activeCount);
        $this->assertSame(3, $trashCount);
        $this->assertSame(6, $negativeMarginCount);

        // Jalankan ulang: harus idempotent (jumlah tidak bertambah).
        $this->seed(DemoSeeder::class);
        $this->assertSame($activeCount, SalesRecord::count());
        $this->assertSame($trashCount, SalesRecord::onlyTrashed()->count());
        $this->assertSame(3, User::count());

        // Diagram Admin bisa render mulus dengan data demo (termasuk MoM & anomali).
        $this->actingAs($admin)
            ->get(route('diagram'))
            ->assertOk()
            ->assertSee('Anomali Margin Negatif')
            ->assertSee('Perbandingan Bulanan (MoM)');

        // Riwayat Sistem menampilkan log demo (created, imported, exported).
        $this->actingAs($admin)
            ->get(route('activity-log'))
            ->assertOk()
            ->assertSee('Import demo 248 baris')
            ->assertSee('Tambah transaksi cabang JKT')
            ->assertSee('Export ringkasan penjualan cabang BDG');
    }
}
