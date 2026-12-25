<?php

namespace Tests\Feature;

use App\Models\OvertimeRequest;
use App\Models\SalesRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OvertimeApprovalAndNormalizeTest extends TestCase
{
    use RefreshDatabase;

    public function test_approval_workflow_keeps_user_blocked_until_admin_approves(): void
    {
        config(['access.overtime_requires_approval' => true]);
        $this->travelOutsideWorkingHours(20, 0);

        $admin = $this->createAdmin();
        $karyawan = $this->createKaryawan('JKT');

        // Submit overtime -> pending, still blocked from /database
        $this->actingAs($karyawan)
            ->post('/lembur/minta', [
                'reason' => 'Rekonsiliasi cabang',
                'duration_minutes' => 90,
            ])
            ->assertRedirect(route('overtime.blocked'))
            ->assertSessionHas('success');

        $overtime = OvertimeRequest::firstOrFail();
        $this->assertSame(OvertimeRequest::STATUS_PENDING, $overtime->status);

        // Still blocked while pending
        $this->actingAs($karyawan)->get('/database')->assertRedirect(route('overtime.blocked'));

        // Duplicate pending request blocked
        $this->actingAs($karyawan)
            ->post('/lembur/minta', [
                'reason' => 'Spam kedua',
                'duration_minutes' => 120,
            ])
            ->assertRedirect(route('overtime.blocked'))
            ->assertSessionHas('error');
        $this->assertDatabaseCount('overtime_requests', 1);

        // Admin sees pending request & approves it
        $this->actingAs($admin)
            ->get('/user-activity-log')
            ->assertOk()
            ->assertSee('Rekonsiliasi cabang');

        $this->actingAs($admin)
            ->post(route('overtime.approve', $overtime))
            ->assertRedirect(route('user-activity-log'))
            ->assertSessionHas('success');

        $overtime->refresh();
        $this->assertSame(OvertimeRequest::STATUS_APPROVED, $overtime->status);
        $this->assertSame($admin->id, $overtime->reviewed_by);

        // Now karyawan can access /database
        $this->actingAs($karyawan)->get('/database')->assertOk();
    }

    public function test_admin_can_reject_pending_overtime_and_karyawan_remains_blocked(): void
    {
        config(['access.overtime_requires_approval' => true]);
        $this->travelOutsideWorkingHours(20, 0);

        $admin = $this->createAdmin();
        $karyawan = $this->createKaryawan('JKT');

        $overtime = OvertimeRequest::factory()->forUser($karyawan)->create([
            'status' => OvertimeRequest::STATUS_PENDING,
            'granted_until' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('overtime.reject', $overtime))
            ->assertRedirect(route('user-activity-log'))
            ->assertSessionHas('success');

        $this->assertSame(OvertimeRequest::STATUS_REJECTED, $overtime->fresh()->status);
        $this->actingAs($karyawan)->get('/database')->assertRedirect(route('overtime.blocked'));
    }

    public function test_normalize_sales_data_command_supports_dry_run_and_apply(): void
    {
        $dirty = SalesRecord::factory()->create([
            'Tanggal' => '05/07/2026',
            'HARGA_JUAL' => '1,250,000.50',
            'PAJAK' => '   ',
        ]);

        // Dry-run does NOT mutate DB
        $this->artisan('sales:normalize-data')
            ->assertSuccessful();

        $this->assertSame('05/07/2026', $dirty->fresh()->Tanggal);
        $this->assertSame('1,250,000.50', $dirty->fresh()->HARGA_JUAL);

        // --apply normalizes date & numbers safely
        $this->artisan('sales:normalize-data', ['--apply' => true])
            ->assertSuccessful();

        $dirty->refresh();
        $this->assertSame('2026-07-05', $dirty->Tanggal);
        $this->assertSame('1250000.50', $dirty->HARGA_JUAL);
        $this->assertSame('0', $dirty->PAJAK);
    }
}
