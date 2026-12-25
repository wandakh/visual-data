<?php

namespace Tests\Feature\Security;

use App\Imports\DatabaseImport;
use App\Models\SalesRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MultiTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'Tanggal' => '2026-07-15',
            'ORG_CODE' => 'JKT',
            'NAMA_CUSTOMER' => 'PT Uji Cabang',
            'KODE_PRODUK' => 'PRD-001',
            'AMMOUNT' => '5',
            'HARGA_JUAL' => '150000',
            'TRX' => '1',
            'TYPE_MITRA' => 'AD',
            'AMMOUNT_FIX' => '5',
            'PRODUK_FIX' => 'PRD-001',
            'BUCKET_NAME' => 'BUCKET-A',
            'Type_Produk' => 'Pulsa',
            'TYPE_BISNIS' => 'B2B',
            'REV_INPPN' => '150000',
            'PAJAK' => '16500',
            'REV_EXPPN' => '133500',
            'Hari' => 'Rabu',
            'Bulan' => 'Juli',
            'KET_PROD' => 'Keterangan uji',
        ], $overrides);
    }

    public function test_karyawan_only_sees_own_branch_records_on_dashboard(): void
    {
        $this->travelToWorkingHours();

        $karyawan = $this->createKaryawan('JKT');
        SalesRecord::factory()->forOrg('JKT')->forCustomer('PT Jakarta')->create();
        SalesRecord::factory()->forOrg('BDG')->forCustomer('PT Bandung')->create();

        $response = $this->actingAs($karyawan)->get('/database?show_all=1');

        $response->assertOk()
            ->assertSee('PT Jakarta')
            ->assertDontSee('PT Bandung');
    }

    public function test_karyawan_cannot_show_or_edit_other_branch_record(): void
    {
        $this->travelToWorkingHours();

        $karyawan = $this->createKaryawan('JKT');
        $jktRecord = SalesRecord::factory()->forOrg('JKT')->create();
        $bdgRecord = SalesRecord::factory()->forOrg('BDG')->create();

        $this->actingAs($karyawan)->get("/database/{$jktRecord->id}")->assertOk();
        $this->actingAs($karyawan)->get("/database/{$bdgRecord->id}")->assertForbidden();

        $this->actingAs($karyawan)->get("/tampilkandata/{$jktRecord->id}")->assertOk();
        $this->actingAs($karyawan)->get("/tampilkandata/{$bdgRecord->id}")->assertForbidden();

        $this->actingAs($karyawan)
            ->post("/updatedata/{$bdgRecord->id}", $this->validPayload(['ORG_CODE' => 'JKT']))
            ->assertForbidden();
    }

    public function test_karyawan_cannot_spoof_org_code_on_create_or_update(): void
    {
        $this->travelToWorkingHours();

        $karyawan = $this->createKaryawan('JKT');

        $this->actingAs($karyawan)
            ->post('/insertdata', $this->validPayload([
                'ORG_CODE' => 'BDG',
                'NAMA_CUSTOMER' => 'PT Spoof Create',
            ]))
            ->assertRedirect(route('database'));

        $created = SalesRecord::where('NAMA_CUSTOMER', 'PT Spoof Create')->firstOrFail();
        $this->assertSame('JKT', $created->ORG_CODE);

        $this->actingAs($karyawan)
            ->post("/updatedata/{$created->id}", $this->validPayload([
                'ORG_CODE' => 'SBY',
                'NAMA_CUSTOMER' => 'PT Spoof Edit',
            ]))
            ->assertRedirect(route('database'));

        $this->assertSame('JKT', $created->fresh()->ORG_CODE);
    }

    public function test_karyawan_dropdown_options_only_include_own_branch(): void
    {
        $this->travelToWorkingHours();

        $karyawan = $this->createKaryawan('JKT');
        SalesRecord::factory()->forOrg('JKT')->forCustomer('PT Jakarta')->create(['KODE_PRODUK' => 'PRD-JKT']);
        SalesRecord::factory()->forOrg('BDG')->forCustomer('PT Bandung')->create(['KODE_PRODUK' => 'PRD-BDG']);

        $response = $this->actingAs($karyawan)->getJson('/sales-record-options');

        $response->assertOk();
        $payload = $response->json();

        $this->assertContains('PRD-JKT', array_values($payload['KODE_PRODUK']));
        $this->assertNotContains('PRD-BDG', array_values($payload['KODE_PRODUK']));
    }

    public function test_karyawan_without_org_code_fails_closed_across_all_endpoints(): void
    {
        $this->travelToWorkingHours();

        $karyawanNoOrg = $this->createKaryawan(null);
        $record = SalesRecord::factory()->forOrg('JKT')->forCustomer('PT Rahasia')->create();

        // Dashboard returns 0 records (fail-closed)
        $this->actingAs($karyawanNoOrg)
            ->get('/database?show_all=1')
            ->assertOk()
            ->assertDontSee('PT Rahasia');

        // Direct record & form access blocked
        $this->actingAs($karyawanNoOrg)->get("/database/{$record->id}")->assertForbidden();
        $this->actingAs($karyawanNoOrg)->get('/tambahdata')->assertForbidden();
        $this->actingAs($karyawanNoOrg)->post('/insertdata', $this->validPayload())->assertForbidden();
        $this->actingAs($karyawanNoOrg)->get("/tampilkandata/{$record->id}")->assertForbidden();
        $this->actingAs($karyawanNoOrg)->post("/updatedata/{$record->id}", $this->validPayload())->assertForbidden();

        // Dropdown options empty
        $opts = $this->actingAs($karyawanNoOrg)->getJson('/sales-record-options')->assertOk()->json();
        $this->assertEmpty($opts['NAMA_CUSTOMER']);

        // Excel import blocked
        $file = UploadedFile::fake()->create('sales.csv', 10, 'text/csv');
        $this->actingAs($karyawanNoOrg)
            ->post('/database-import', ['excel_file' => $file])
            ->assertRedirect(route('database'))
            ->assertSessionHas('error');

        // DatabaseImport itself fails closed
        $import = new DatabaseImport(null, enforceOrgScope: true);
        $this->assertNull($import->model([
            'tanggal' => '2026-07-15',
            'nama_customer' => 'PT Rahasia',
            'org_code' => 'JKT',
        ]));
        $this->assertSame(1, $import->ditolakOrgCode);
    }

    public function test_admin_cannot_clear_karyawan_org_code_to_empty(): void
    {
        $admin = $this->createAdmin();
        $karyawan = $this->createKaryawan('JKT');

        $this->actingAs($admin)
            ->post(route('user-management.org-code', $karyawan), ['org_code' => ''])
            ->assertSessionHasErrors('org_code');

        $this->assertSame('JKT', $karyawan->fresh()->org_code);
    }

    public function test_admin_can_access_all_branches(): void
    {
        $admin = $this->createAdmin();
        $jkt = SalesRecord::factory()->forOrg('JKT')->forCustomer('PT Jakarta')->create();
        $bdg = SalesRecord::factory()->forOrg('BDG')->forCustomer('PT Bandung')->create();

        $this->actingAs($admin)
            ->get('/database?show_all=1')
            ->assertOk()
            ->assertSee('PT Jakarta')
            ->assertSee('PT Bandung');

        $this->actingAs($admin)->get("/database/{$jkt->id}")->assertOk();
        $this->actingAs($admin)->get("/database/{$bdg->id}")->assertOk();
    }
}
