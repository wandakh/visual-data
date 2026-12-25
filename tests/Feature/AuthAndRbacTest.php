<?php

namespace Tests\Feature;

use App\Models\UserActivityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthAndRbacTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_and_logout_via_post_only(): void
    {
        $admin = $this->createAdmin([
            'email' => 'admin@kisel.test',
            'password' => 'Secret123',
        ]);

        // Login normalizes uppercase/whitespace email
        $this->post('/sesi/login', [
            'email' => 'ADMIN@KISEL.TEST',
            'password' => 'Secret123',
        ])->assertRedirect('/database')
            ->assertSessionHas('success');

        $this->assertAuthenticatedAs($admin);
        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $admin->id,
            'action' => 'login',
        ]);

        // GET logout is rejected (prevents CSRF logout)
        $this->get('/sesi/logout')->assertMethodNotAllowed();
        $this->assertAuthenticatedAs($admin);

        // POST logout succeeds and logs activity
        $this->post('/sesi/logout')->assertRedirect('/sesi');
        $this->assertGuest();
        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $admin->id,
            'action' => 'logout',
        ]);
    }

    public function test_failed_login_logs_ip_and_rate_limits_per_email_plus_ip(): void
    {
        $this->createAdmin([
            'email' => 'target@kisel.test',
            'password' => 'Correct123',
        ]);
        $other = $this->createAdmin([
            'email' => 'other@kisel.test',
            'password' => 'Correct123',
        ]);

        RateLimiter::clear('target@kisel.test|127.0.0.1');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/sesi/login', [
                'email' => 'target@kisel.test',
                'password' => 'WrongPass1',
            ])->assertRedirect('/sesi');
        }

        // 6th attempt for same email+IP is throttled
        $this->post('/sesi/login', [
            'email' => 'target@kisel.test',
            'password' => 'WrongPass1',
        ])->assertStatus(429);

        // Failed login audit log contains IP & UA metadata
        $log = UserActivityLog::where('action', 'login_failed')->latest('id')->firstOrFail();
        $this->assertStringContainsString('IP:', $log->description);
        $this->assertStringContainsString('UA:', $log->description);

        // Different email on the same office IP is NOT locked out
        $this->post('/sesi/login', [
            'email' => 'other@kisel.test',
            'password' => 'Correct123',
        ])->assertRedirect('/database');
        $this->assertAuthenticatedAs($other);
    }

    public function test_deactivated_user_cannot_login_but_historical_logs_remain_visible(): void
    {
        $admin = $this->createAdmin();
        $karyawan = $this->createKaryawan('JKT', [
            'name' => 'Budi Resign',
            'email' => 'budi@kisel.test',
            'password' => 'Password123',
        ]);

        UserActivityLog::record('login', $karyawan->id, 'Budi Resign login ke sistem');
        $karyawan->delete(); // soft delete

        // Deactivated user cannot log in
        $this->post('/sesi/login', [
            'email' => 'budi@kisel.test',
            'password' => 'Password123',
        ])->assertRedirect('/sesi');
        $this->assertGuest();

        // Admin still sees Budi Resign's historical login log
        $this->actingAs($admin)
            ->get('/user-activity-log?show_all=1')
            ->assertOk()
            ->assertSee('Budi Resign');
    }

    public function test_admin_only_routes_are_protected_by_granular_permissions(): void
    {
        $this->travelToWorkingHours();

        $admin = $this->createAdmin();
        $karyawan = $this->createKaryawan('JKT');

        $adminRoutes = [
            '/database/trash',
            '/activity-log',
            '/user-activity-log',
            '/kelola-user',
        ];

        foreach ($adminRoutes as $route) {
            $this->actingAs($karyawan)->get($route)->assertForbidden();
            $this->actingAs($admin)->get($route)->assertOk();
        }
    }
}
