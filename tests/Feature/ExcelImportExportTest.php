<?php

namespace Tests\Feature;

use App\Exports\DatabaseExport;
use App\Exports\DatabaseSummaryExport;
use App\Jobs\ProcessSalesImportJob;
use App\Models\ImportJob;
use App\Models\SalesRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class ExcelImportExportTest extends TestCase
{
    use RefreshDatabase;

    private function sampleCsvContent(): string
    {
        return implode("\n", [
            'Tanggal,ORG_CODE,NAMA_CUSTOMER,KODE_PRODUK,AMMOUNT,HARGA_JUAL,TRX,TYPE_MITRA,AMMOUNT_FIX,PRODUK_FIX,BUCKET_NAME,Type_Produk,TYPE_BISNIS,REV_INPPN,PAJAK,REV_EXPPN,HPP,TOTAL_HPP_INPPN,TOTAL_HPP_EXPPN,Margin_INPPN,Margin_EXPPN,Hari,Bulan,KET_PROD',
            '2026-07-15,JKT,PT Jakarta Import,PRD-1,5,100000,1,AD,5,PRD-1,B1,Pulsa,B2B,100000,11000,89000,70000,77700,70000,22300,19000,Rabu,Juli,OK',
            '2026-07-16,BDG,PT Bandung Import,PRD-2,3,80000,1,RS,3,PRD-2,B2,Data,B2C,80000,8800,71200,50000,55500,50000,24500,21200,Kamis,Juli,OK',
        ]);
    }

    public function test_admin_can_import_all_branches_from_csv(): void
    {
        $admin = $this->createAdmin();
        $file = UploadedFile::fake()->createWithContent('sales.csv', $this->sampleCsvContent());

        $this->actingAs($admin)
            ->post('/database-import', ['excel_file' => $file])
            ->assertRedirect(route('database'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('databases', 2);
        $this->assertDatabaseHas('databases', ['ORG_CODE' => 'JKT', 'NAMA_CUSTOMER' => 'PT Jakarta Import']);
        $this->assertDatabaseHas('databases', ['ORG_CODE' => 'BDG', 'NAMA_CUSTOMER' => 'PT Bandung Import']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'imported', 'user_id' => $admin->id]);
    }

    public function test_karyawan_import_accepts_own_branch_and_rejects_other_branch_rows(): void
    {
        $this->travelToWorkingHours();

        $karyawan = $this->createKaryawan('JKT');
        $file = UploadedFile::fake()->createWithContent('sales.csv', $this->sampleCsvContent());

        $this->actingAs($karyawan)
            ->post('/database-import', ['excel_file' => $file])
            ->assertRedirect(route('database'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('databases', 1);
        $this->assertDatabaseHas('databases', ['ORG_CODE' => 'JKT', 'NAMA_CUSTOMER' => 'PT Jakarta Import']);
        $this->assertDatabaseMissing('databases', ['ORG_CODE' => 'BDG']);
    }

    public function test_export_downloads_sanitized_files_and_respects_view_margin_permission(): void
    {
        $this->travelToWorkingHours();
        Excel::fake();

        $admin = $this->createAdmin();
        $karyawan = $this->createKaryawan('JKT');
        SalesRecord::factory()->forOrg('JKT')->forCustomer('PT Maju/Mundur & Co')->create();

        // Karyawan full export: sanitized filename & no HPP/Margin columns
        $this->actingAs($karyawan)
            ->get('/database-export?show_all=1&export_type=semua&filter_export=PT+Maju')
            ->assertOk();

        $expectedSlug = Str::slug('PT Maju/Mundur & Co', '_');
        $this->assertDoesNotMatchRegularExpression('/[\/\\\\&\s]/', $expectedSlug);

        Excel::assertDownloaded("{$expectedSlug}_semua_".date('Y-m-d').'.xlsx', function (DatabaseExport $export) {
            return ! in_array('HPP', $export->headings(), true)
                && ! in_array('Margin_INPPN', $export->headings(), true);
        });

        // Admin summary export: includes margin columns
        $this->actingAs($admin)
            ->get('/database-export?show_all=1&export_type=summary')
            ->assertOk();

        Excel::assertDownloaded('summary_'.date('Y-m-d').'.xlsx', function (DatabaseSummaryExport $export) {
            return in_array('Total Margin In PPN', $export->headings(), true);
        });

        $this->assertDatabaseHas('activity_logs', ['action' => 'exported', 'user_id' => $karyawan->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'exported', 'user_id' => $admin->id]);
    }

    public function test_dashboard_clamps_invalid_per_page_values(): void
    {
        $admin = $this->createAdmin();
        SalesRecord::factory()->count(12)->create();

        $this->actingAs($admin)
            ->get('/database?show_all=1&per_page=0')
            ->assertOk()
            ->assertViewHas('data', fn ($paginator) => $paginator->perPage() === 10);

        $this->actingAs($admin)
            ->get('/database?show_all=1&per_page=999999')
            ->assertOk()
            ->assertViewHas('data', fn ($paginator) => $paginator->perPage() === 10);

        $this->actingAs($admin)
            ->get('/database?show_all=1&per_page=50')
            ->assertOk()
            ->assertViewHas('data', fn ($paginator) => $paginator->perPage() === 50);
    }

    public function test_import_parses_indonesian_dd_mm_yyyy_dates_correctly(): void
    {
        $admin = $this->createAdmin();
        $csv = implode("\n", [
            'Tanggal,ORG_CODE,NAMA_CUSTOMER,KODE_PRODUK,HARGA_JUAL',
            '05/07/2026,JKT,PT Tanggal Indo,PRD-1,50000',
            '25-12-2026,JKT,PT Tanggal Dash,PRD-2,60000',
        ]);
        $file = UploadedFile::fake()->createWithContent('dates.csv', $csv);

        $this->actingAs($admin)
            ->post('/database-import', ['excel_file' => $file])
            ->assertRedirect(route('database'))
            ->assertSessionHas('success');

        // 05/07/2026 = 5 Juli 2026 (bukan 7 Mei 2026)
        $this->assertDatabaseHas('databases', [
            'NAMA_CUSTOMER' => 'PT Tanggal Indo',
            'Tanggal' => '2026-07-05',
        ]);
        $this->assertDatabaseHas('databases', [
            'NAMA_CUSTOMER' => 'PT Tanggal Dash',
            'Tanggal' => '2026-12-25',
        ]);
    }

    public function test_duplicate_file_hash_is_blocked_unless_allow_duplicate_is_checked(): void
    {
        $admin = $this->createAdmin();
        $csv = $this->sampleCsvContent();

        $file1 = UploadedFile::fake()->createWithContent('sales.csv', $csv);
        $this->actingAs($admin)
            ->post('/database-import', ['excel_file' => $file1])
            ->assertRedirect(route('database'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('databases', 2);

        // Identical file rejected by default
        $file2 = UploadedFile::fake()->createWithContent('sales_copy.csv', $csv);
        $this->actingAs($admin)
            ->post('/database-import', ['excel_file' => $file2])
            ->assertRedirect(route('database'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('databases', 2);

        // Allowed when allow_duplicate=1
        $file3 = UploadedFile::fake()->createWithContent('sales_copy2.csv', $csv);
        $this->actingAs($admin)
            ->post('/database-import', ['excel_file' => $file3, 'allow_duplicate' => '1'])
            ->assertRedirect(route('database'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('databases', 4);
    }

    public function test_background_import_dispatches_job_and_executes_with_status_tracking(): void
    {
        Queue::fake();

        $admin = $this->createAdmin();
        $file = UploadedFile::fake()->createWithContent('queued.csv', $this->sampleCsvContent());

        $this->actingAs($admin)
            ->post('/database-import', [
                'excel_file' => $file,
                'run_in_background' => '1',
            ])
            ->assertRedirect(route('database'))
            ->assertSessionHas('success');

        $importJob = ImportJob::firstOrFail();
        $this->assertSame(ImportJob::STATUS_PENDING, $importJob->status);
        Queue::assertPushed(ProcessSalesImportJob::class, fn ($job) => $job->importJobId === $importJob->id);

        // Execute job synchronously to verify end-to-end processing & cleanup
        (new ProcessSalesImportJob($importJob->id))->handle();

        $importJob->refresh();
        $this->assertSame(ImportJob::STATUS_COMPLETED, $importJob->status);
        $this->assertSame(2, $importJob->imported_rows);
        $this->assertDatabaseCount('databases', 2);
        $this->assertFalse(Storage::disk('local')->exists($importJob->stored_path));

        // Status JSON endpoint returns latest job
        $this->actingAs($admin)
            ->getJson(route('database.import.status'))
            ->assertOk()
            ->assertJsonPath('job.status', 'completed')
            ->assertJsonPath('job.imported_rows', 2);
    }

    public function test_import_modal_hides_background_queue_option_when_queue_driver_is_sync(): void
    {
        $admin = $this->createAdmin();

        config(['queue.default' => 'sync']);
        $this->actingAs($admin)
            ->get('/database')
            ->assertOk()
            ->assertDontSee('name="run_in_background"', false);

        config(['queue.default' => 'database']);
        $this->actingAs($admin)
            ->get('/database')
            ->assertOk()
            ->assertSee('name="run_in_background"', false);
    }

    public function test_excel_batch_import_invalidates_cached_customer_options(): void
    {
        $admin = $this->createAdmin();

        // Prime cache before import
        $this->assertTrue(SalesRecord::customerOptions($admin)->isEmpty());

        $file = UploadedFile::fake()->createWithContent('fresh.csv', $this->sampleCsvContent());
        $this->actingAs($admin)
            ->post('/database-import', ['excel_file' => $file])
            ->assertRedirect(route('database'))
            ->assertSessionHas('success');

        $customers = SalesRecord::customerOptions($admin);
        $this->assertTrue($customers->has('PT Jakarta Import'));
        $this->assertTrue($customers->has('PT Bandung Import'));
    }
}
