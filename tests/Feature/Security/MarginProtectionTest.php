<?php

namespace Tests\Feature\Security;

use App\Exports\DatabaseExport;
use App\Exports\DatabaseSummaryExport;
use App\Models\SalesRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MarginProtectionTest extends TestCase
{
    use RefreshDatabase;

    private function baseFormPayload(array $overrides = []): array
    {
        return array_merge([
            'Tanggal' => '2026-07-15',
            'ORG_CODE' => 'JKT',
            'NAMA_CUSTOMER' => 'PT Margin Uji',
            'KODE_PRODUK' => 'PRD-100',
            'AMMOUNT' => '10',
            'HARGA_JUAL' => '200000',
            'TRX' => '2',
            'TYPE_MITRA' => 'AD',
            'AMMOUNT_FIX' => '10',
            'PRODUK_FIX' => 'PRD-100',
            'BUCKET_NAME' => 'BUCKET-A',
            'Type_Produk' => 'Pulsa',
            'TYPE_BISNIS' => 'B2B',
            'REV_INPPN' => '200000',
            'PAJAK' => '22000',
            'REV_EXPPN' => '178000',
            'Hari' => 'Rabu',
            'Bulan' => 'Juli',
            'KET_PROD' => 'Test produk',
        ], $overrides);
    }

    public function test_show_json_hides_hpp_and_margin_for_karyawan_but_includes_for_admin(): void
    {
        $this->travelToWorkingHours();

        $admin = $this->createAdmin();
        $karyawan = $this->createKaryawan('JKT');
        $record = SalesRecord::factory()->forOrg('JKT')->withFinancials(200000, 120000, 80000, 75000)->create();

        $staffJson = $this->actingAs($karyawan)->getJson("/database/{$record->id}")->assertOk()->json();
        foreach (SalesRecord::SENSITIVE_FINANCIAL_COLUMNS as $col) {
            $this->assertArrayNotHasKey($col, $staffJson);
        }

        $adminJson = $this->actingAs($admin)->getJson("/database/{$record->id}")->assertOk()->json();
        foreach (SalesRecord::SENSITIVE_FINANCIAL_COLUMNS as $col) {
            $this->assertArrayHasKey($col, $adminJson);
        }
    }

    public function test_dropdown_options_json_omits_hpp_and_margin_for_karyawan(): void
    {
        $this->travelToWorkingHours();

        $admin = $this->createAdmin();
        $karyawan = $this->createKaryawan('JKT');
        SalesRecord::factory()->forOrg('JKT')->forCustomer('PT Alpha')->create();

        foreach (['/sales-record-options', '/sales-record-options?customer=PT+Alpha'] as $url) {
            $staffJson = $this->actingAs($karyawan)->getJson($url)->assertOk()->json();
            foreach (SalesRecord::SENSITIVE_FINANCIAL_COLUMNS as $col) {
                $this->assertArrayNotHasKey($col, $staffJson);
            }

            $adminJson = $this->actingAs($admin)->getJson($url)->assertOk()->json();
            foreach (SalesRecord::SENSITIVE_FINANCIAL_COLUMNS as $col) {
                $this->assertArrayHasKey($col, $adminJson);
            }
        }
    }

    public function test_create_and_edit_forms_hide_hpp_and_margin_inputs_for_karyawan(): void
    {
        $this->travelToWorkingHours();

        $admin = $this->createAdmin();
        $karyawan = $this->createKaryawan('JKT');
        $record = SalesRecord::factory()->forOrg('JKT')->create();

        $this->actingAs($karyawan)
            ->get('/tambahdata')
            ->assertOk()
            ->assertDontSee('name="HPP"', false)
            ->assertDontSee('name="Margin_INPPN"', false);

        $this->actingAs($karyawan)
            ->get("/tampilkandata/{$record->id}")
            ->assertOk()
            ->assertDontSee('name="HPP"', false)
            ->assertDontSee('name="Margin_INPPN"', false);

        $this->actingAs($admin)
            ->get("/tampilkandata/{$record->id}")
            ->assertOk()
            ->assertSee('name="HPP"', false)
            ->assertSee('name="Margin_INPPN"', false);
    }

    public function test_karyawan_create_defaults_hpp_and_margin_to_zero_even_when_spoofed(): void
    {
        $this->travelToWorkingHours();

        $karyawan = $this->createKaryawan('JKT');

        $this->actingAs($karyawan)
            ->post('/insertdata', $this->baseFormPayload([
                'NAMA_CUSTOMER' => 'PT Karyawan Input',
                'HPP' => '999999',
                'TOTAL_HPP_INPPN' => '999999',
                'TOTAL_HPP_EXPPN' => '999999',
                'Margin_INPPN' => '888888',
                'Margin_EXPPN' => '777777',
            ]))
            ->assertRedirect(route('database'));

        $created = SalesRecord::where('NAMA_CUSTOMER', 'PT Karyawan Input')->firstOrFail();
        foreach (SalesRecord::SENSITIVE_FINANCIAL_COLUMNS as $col) {
            $this->assertSame('0', $created->{$col});
        }
    }

    public function test_karyawan_edit_preserves_existing_hpp_and_margin_even_when_spoofed(): void
    {
        $this->travelToWorkingHours();

        $karyawan = $this->createKaryawan('JKT');
        $record = SalesRecord::factory()->forOrg('JKT')->withFinancials(200000, 120000, 80000, 75000)->create();

        $this->actingAs($karyawan)
            ->post("/updatedata/{$record->id}", $this->baseFormPayload([
                'NAMA_CUSTOMER' => 'PT Diedit Karyawan',
                'HPP' => '1',
                'TOTAL_HPP_INPPN' => '1',
                'TOTAL_HPP_EXPPN' => '1',
                'Margin_INPPN' => '1',
                'Margin_EXPPN' => '1',
            ]))
            ->assertRedirect(route('database'));

        $record->refresh();
        $this->assertSame('PT Diedit Karyawan', $record->NAMA_CUSTOMER);
        $this->assertSame('120000', $record->HPP);
        $this->assertSame('80000', $record->Margin_INPPN);
        $this->assertSame('75000', $record->Margin_EXPPN);
    }

    public function test_dashboard_detail_panel_hides_financial_section_for_karyawan(): void
    {
        $this->travelToWorkingHours();

        $admin = $this->createAdmin();
        $karyawan = $this->createKaryawan('JKT');
        SalesRecord::factory()->forOrg('JKT')->withFinancials(200000, 123456, 76544, 65432)->create();

        $this->actingAs($karyawan)
            ->get('/database?show_all=1')
            ->assertOk()
            ->assertDontSee('Finansial (Rahasia)')
            ->assertDontSee('123.456');

        $this->actingAs($admin)
            ->get('/database?show_all=1')
            ->assertOk()
            ->assertSee('Finansial (Rahasia)')
            ->assertSee('123.456');
    }

    public function test_exports_exclude_margin_when_not_permitted_and_sanitize_excel_formulas(): void
    {
        $record = SalesRecord::factory()->forOrg('JKT')->withFinancials(100000, 120000, -20000, -15000.5)->create([
            'NAMA_CUSTOMER' => '=SUM(1+1)',
            'KODE_PRODUK' => '+cmd|calc',
            'KET_PROD' => '-2+3',
        ]);

        // Karyawan export (includeSensitive: false)
        $staffExport = new DatabaseExport(SalesRecord::query()->whereKey($record->id), false);
        $this->assertNotContains('HPP', $staffExport->headings());
        $this->assertNotContains('Margin_INPPN', $staffExport->headings());
        $staffRow = $staffExport->map($staffExport->query()->firstOrFail());
        $this->assertCount(count($staffExport->headings()), $staffRow);
        $this->assertSame("'=SUM(1+1)", $staffRow[2]);
        $this->assertSame("'+cmd|calc", $staffRow[3]);
        $this->assertSame("'-2+3", end($staffRow));

        // Admin export (includeSensitive: true) preserves negative numbers
        $adminExport = new DatabaseExport(SalesRecord::query()->whereKey($record->id), true);
        $this->assertContains('HPP', $adminExport->headings());
        $this->assertContains('Margin_INPPN', $adminExport->headings());
        $adminRow = $adminExport->map($adminExport->query()->firstOrFail());
        $this->assertCount(count($adminExport->headings()), $adminRow);
        $this->assertSame('-20000', $adminRow[19]);
        $this->assertSame('-15000.5', $adminRow[20]);

        // Summary export (SQL GROUP BY FromQuery)
        $staffSummary = new DatabaseSummaryExport(SalesRecord::query()->whereKey($record->id), false);
        $this->assertNotContains('Total Margin In PPN', $staffSummary->headings());
        $staffSummaryRow = $staffSummary->map($staffSummary->query()->firstOrFail());
        $this->assertCount(4, $staffSummaryRow);
        $this->assertSame("'=SUM(1+1)", $staffSummaryRow[0]);

        $adminSummary = new DatabaseSummaryExport(SalesRecord::query()->whereKey($record->id), true);
        $this->assertContains('Total Margin In PPN', $adminSummary->headings());
        $adminSummaryRow = $adminSummary->map($adminSummary->query()->firstOrFail());
        $this->assertCount(6, $adminSummaryRow);
        $this->assertSame(-20000.0, $adminSummaryRow[4]);
        $this->assertSame(-15000.5, $adminSummaryRow[5]);
    }

    public function test_exports_sanitize_leading_whitespace_and_pipe_formulas(): void
    {
        $record = SalesRecord::factory()->forOrg('JKT')->withFinancials(100000, 120000, -20000, -15000.5)->create([
            'NAMA_CUSTOMER' => ' =HYPERLINK("http://evil")',
            'KODE_PRODUK' => "\n=1+1",
            'KET_PROD' => '|calc',
        ]);

        $export = new DatabaseExport(SalesRecord::query()->whereKey($record->id), true);
        $row = $export->map($export->query()->firstOrFail());

        $this->assertSame("' =HYPERLINK(\"http://evil\")", $row[2]);
        $this->assertSame("'\n=1+1", $row[3]);
        $this->assertSame("'|calc", end($row));
        $this->assertSame('-20000', $row[19]);
    }

    public function test_karyawan_excel_import_zeroes_sensitive_financial_columns_while_admin_preserves_them(): void
    {
        $this->travelToWorkingHours();

        $karyawan = $this->createKaryawan('JKT');
        $admin = $this->createAdmin();

        $csv = implode("\n", [
            'Tanggal,ORG_CODE,NAMA_CUSTOMER,KODE_PRODUK,HARGA_JUAL,HPP,TOTAL_HPP_INPPN,TOTAL_HPP_EXPPN,Margin_INPPN,Margin_EXPPN',
            '2026-07-15,JKT,PT Karyawan CSV,PRD-1,200000,120000,133200,120000,66800,58000',
        ]);

        $staffFile = UploadedFile::fake()->createWithContent('staff.csv', $csv);
        $this->actingAs($karyawan)
            ->post('/database-import', ['excel_file' => $staffFile])
            ->assertRedirect(route('database'))
            ->assertSessionHas('success');

        $staffRecord = SalesRecord::where('NAMA_CUSTOMER', 'PT Karyawan CSV')->firstOrFail();
        foreach (SalesRecord::SENSITIVE_FINANCIAL_COLUMNS as $col) {
            $this->assertSame('0', $staffRecord->{$col});
        }

        $adminCsv = implode("\n", [
            'Tanggal,ORG_CODE,NAMA_CUSTOMER,KODE_PRODUK,HARGA_JUAL,HPP,TOTAL_HPP_INPPN,TOTAL_HPP_EXPPN,Margin_INPPN,Margin_EXPPN',
            '2026-07-16,JKT,PT Admin CSV,PRD-2,200000,120000,133200,120000,66800,58000',
        ]);
        $adminFile = UploadedFile::fake()->createWithContent('admin.csv', $adminCsv);
        $this->actingAs($admin)
            ->post('/database-import', ['excel_file' => $adminFile])
            ->assertRedirect(route('database'))
            ->assertSessionHas('success');

        $adminRecord = SalesRecord::where('NAMA_CUSTOMER', 'PT Admin CSV')->firstOrFail();
        $this->assertSame('120000', $adminRecord->HPP);
        $this->assertSame('66800', $adminRecord->Margin_INPPN);
        $this->assertSame('58000', $adminRecord->Margin_EXPPN);
    }

    public function test_invalid_export_type_redirects_with_error_flash(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get('/database-export?export_type=hack')
            ->assertRedirect(route('database'))
            ->assertSessionHas('error');
    }
}
