<?php

namespace Tests\Feature;

use App\Models\SalesRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiagramAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_diagram_computes_sql_aggregates_and_paginates_top_customer_transactions(): void
    {
        $admin = $this->createAdmin();

        SalesRecord::factory()
            ->count(30)
            ->forOrg('JKT')
            ->forCustomer('PT Besar')
            ->onDate('2026-07-15')
            ->withFinancials(100000, 70000, 20000, 10000)
            ->create(['Type_Produk' => 'Pulsa']);

        SalesRecord::factory()
            ->count(2)
            ->forOrg('BDG')
            ->forCustomer('PT Kecil')
            ->onDate('2026-07-16')
            ->withFinancials(50000, 30000, 10000, 5000)
            ->create(['Type_Produk' => 'Data']);

        $response = $this->actingAs($admin)->get('/diagram?tahun=2026&bulan=7');

        $response->assertOk()
            ->assertViewHas('topCustomerName', 'PT Besar')
            ->assertViewHas('topCustomerCount', 30)
            ->assertViewHas('topCustomerRevenue', 3000000.0)
            ->assertViewHas('topCustomerProfit', 900000.0)
            ->assertViewHas('topCustomerTransactions', fn ($paginator) => $paginator->perPage() === 25 && $paginator->total() === 30)
            ->assertViewHas('topCabang', fn ($cabang) => $cabang->count() === 2 && $cabang[0]['org_code'] === 'JKT')
            ->assertViewHas('komposisiProduk', fn ($komposisi) => $komposisi['Pulsa'] === 30 && $komposisi['Data'] === 2);
    }

    public function test_karyawan_diagram_is_scoped_to_own_branch_and_never_exposes_profit_or_margin(): void
    {
        $this->travelToWorkingHours();

        $karyawan = $this->createKaryawan('JKT');

        SalesRecord::factory()
            ->forOrg('JKT')
            ->forCustomer('PT Cabang JKT')
            ->onDate('2026-07-15')
            ->withFinancials(200000, 100000, 55555, 44444)
            ->create();

        SalesRecord::factory()
            ->forOrg('BDG')
            ->forCustomer('PT Cabang BDG')
            ->onDate('2026-07-15')
            ->create();

        $response = $this->actingAs($karyawan)->get('/diagram');

        $response->assertOk()
            ->assertSee('PT Cabang JKT')
            ->assertDontSee('PT Cabang BDG')
            ->assertDontSee('Total Keuntungan')
            ->assertDontSee('55.555')
            ->assertViewHas('topCustomerProfit', null)
            ->assertViewHas('topCustomerTransactions', function ($paginator) {
                $first = $paginator->first()->toArray();

                return ! array_key_exists('Margin_INPPN', $first)
                    && ! array_key_exists('Margin_EXPPN', $first);
            });
    }

    public function test_karyawan_without_org_code_sees_empty_diagram(): void
    {
        $this->travelToWorkingHours();

        $karyawanNoOrg = $this->createKaryawan(null);
        SalesRecord::factory()->forOrg('JKT')->forCustomer('PT Rahasia')->create();

        $this->actingAs($karyawanNoOrg)
            ->get('/diagram')
            ->assertOk()
            ->assertViewHas('topCustomerName', null)
            ->assertDontSee('PT Rahasia');
    }

    public function test_diagram_computes_mom_comparison_and_admin_only_negative_margin_anomalies(): void
    {
        $this->travelToWorkingHours();

        $admin = $this->createAdmin();
        $karyawan = $this->createKaryawan('JKT');

        // Bulan Juni 2026: 1 transaksi, pendapatan 100.000, profit 30.000
        SalesRecord::factory()
            ->forOrg('JKT')
            ->onDate('2026-06-15')
            ->withFinancials(100000, 70000, 20000, 10000)
            ->create();

        // Bulan Juli 2026: 2 transaksi (1 normal + 1 margin negatif)
        SalesRecord::factory()
            ->forOrg('JKT')
            ->onDate('2026-07-10')
            ->withFinancials(200000, 120000, 50000, 30000)
            ->create();

        SalesRecord::factory()
            ->forOrg('JKT')
            ->forCustomer('PT Rugi')
            ->onDate('2026-07-12')
            ->withFinancials(50000, 80000, -25000, -30000)
            ->create();

        // Admin: dapat MoM lengkap (+100% transaksi, +150% pendapatan) + 1 anomali
        $this->actingAs($admin)
            ->get('/diagram?tahun=2026&bulan=7')
            ->assertOk()
            ->assertSee('Deteksi Anomali Margin Negatif')
            ->assertSee('PT Rugi')
            ->assertViewHas('mom', function (array $mom) {
                return $mom['transaksi']['current'] === 2
                    && $mom['transaksi']['previous'] === 1
                    && $mom['transaksi']['delta_pct'] === 100.0
                    && $mom['pendapatan']['current'] === 250000.0
                    && $mom['pendapatan']['previous'] === 100000.0
                    && $mom['pendapatan']['delta_pct'] === 150.0
                    && isset($mom['keuntungan']);
            })
            ->assertViewHas('anomaliMargin', fn (array $a) => $a['total'] === 1 && $a['items']->first()->NAMA_CUSTOMER === 'PT Rugi');

        // Karyawan: dapat MoM transaksi & pendapatan SAJA, tanpa keuntungan & tanpa panel anomali
        $this->actingAs($karyawan)
            ->get('/diagram?tahun=2026&bulan=7')
            ->assertOk()
            ->assertDontSee('Deteksi Anomali Margin Negatif')
            ->assertViewHas('mom', fn (array $mom) => ! array_key_exists('keuntungan', $mom))
            ->assertViewHas('anomaliMargin', null);
    }
}
