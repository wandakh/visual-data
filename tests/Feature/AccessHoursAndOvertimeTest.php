<?php

namespace Tests\Feature;

use App\Models\OvertimeRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessHoursAndOvertimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_karyawan_can_access_dashboard_during_working_hours(): void
    {
        $this->travelToWorkingHours(10, 30);

        $karyawan = $this->createKaryawan('JKT');

        $this->actingAs($karyawan)->get('/database')->assertOk();
    }

    public function test_karyawan_is_redirected_to_overtime_page_outside_working_hours(): void
    {
        $this->travelOutsideWorkingHours(20, 0);

        $karyawan = $this->createKaryawan('JKT');

        $this->actingAs($karyawan)
            ->get('/database')
            ->assertRedirect(route('overtime.blocked'));

        $this->actingAs($karyawan)->get('/lembur')->assertOk();
    }

    public function test_admin_has_24_hour_access_outside_working_hours(): void
    {
        $this->travelOutsideWorkingHours(23, 30);

        $admin = $this->createAdmin();

        $this->actingAs($admin)->get('/database')->assertOk();
    }

    public function test_karyawan_can_request_overtime_outside_hours_and_blocked_again_when_expired(): void
    {
        $this->travelOutsideWorkingHours(19, 0);

        $karyawan = $this->createKaryawan('JKT');

        // Request 60 minutes overtime
        $this->actingAs($karyawan)
            ->post('/lembur/minta', [
                'reason' => 'Rekap akhir bulan',
                'duration_minutes' => 60,
            ])
            ->assertRedirect(route('database'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('overtime_requests', 1);
        $this->actingAs($karyawan)->get('/database')->assertOk();

        // Advance time 65 minutes -> expired
        $this->travelOutsideWorkingHours(20, 5);
        $this->actingAs($karyawan)
            ->get('/database')
            ->assertRedirect(route('overtime.blocked'));
    }

    public function test_overtime_request_is_blocked_during_working_hours_and_when_already_active(): void
    {
        $karyawan = $this->createKaryawan('JKT');

        // Blocked during working hours
        $this->travelToWorkingHours(11, 0);
        $this->actingAs($karyawan)
            ->post('/lembur/minta', [
                'reason' => 'Coba spam',
                'duration_minutes' => 60,
            ])
            ->assertRedirect(route('database'))
            ->assertSessionHas('error');
        $this->assertDatabaseCount('overtime_requests', 0);

        // Outside working hours: 1st succeeds, 2nd while active is blocked
        $this->travelOutsideWorkingHours(19, 30);
        OvertimeRequest::factory()->forUser($karyawan)->create([
            'granted_until' => now()->addHours(2),
        ]);

        $this->actingAs($karyawan)
            ->post('/lembur/minta', [
                'reason' => 'Coba perpanjang spam',
                'duration_minutes' => 480,
            ])
            ->assertRedirect(route('database'))
            ->assertSessionHas('error');
        $this->assertDatabaseCount('overtime_requests', 1);
    }
}
