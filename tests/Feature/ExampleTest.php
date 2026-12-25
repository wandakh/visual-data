<?php

namespace Tests\Feature;

use App\Models\OvertimeRequest;
use App\Models\SalesRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_from_root(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/sesi');
    }

    public function test_authenticated_admin_is_redirected_to_database_from_root(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)->get('/');

        $response->assertRedirect('/database');
    }

    public function test_factories_create_valid_records(): void
    {
        $karyawan = $this->createKaryawan('JKT');
        $record = SalesRecord::factory()->forOrg('JKT')->create();
        $overtime = OvertimeRequest::factory()->forUser($karyawan)->create();

        $this->assertDatabaseHas('databases', [
            'id' => $record->id,
            'ORG_CODE' => 'JKT',
        ]);
        $this->assertDatabaseHas('overtime_requests', [
            'id' => $overtime->id,
            'user_id' => $karyawan->id,
        ]);
    }

    public function test_health_endpoint_returns_ok(): void
    {
        $this->get('/health')
            ->assertOk()
            ->assertSeeText('ok');
    }
}
