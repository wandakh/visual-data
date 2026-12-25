<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_change_own_password_with_correct_current_password(): void
    {
        $this->travelToWorkingHours();

        $karyawan = $this->createKaryawan('JKT', ['password' => 'OldPass123']);

        // Wrong current password rejected
        $this->actingAs($karyawan)
            ->post(route('profile.password'), [
                'current_password' => 'WrongPass1',
                'password' => 'NewPass123',
                'password_confirmation' => 'NewPass123',
            ])
            ->assertSessionHasErrors('current_password');

        // Correct current password succeeds
        $this->actingAs($karyawan)
            ->post(route('profile.password'), [
                'current_password' => 'OldPass123',
                'password' => 'NewPass123',
                'password_confirmation' => 'NewPass123',
            ])
            ->assertRedirect(route('profile'))
            ->assertSessionHas('success');

        $this->assertTrue(Hash::check('NewPass123', $karyawan->fresh()->password));
        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $karyawan->id,
            'action' => 'password_changed',
        ]);
    }

    public function test_admin_can_reset_user_password_and_purge_active_sessions(): void
    {
        $admin = $this->createAdmin();
        $karyawan = $this->createKaryawan('JKT', ['password' => 'Initial123']);

        DB::table('sessions')->insert([
            'id' => 'sess-karyawan-1',
            'user_id' => $karyawan->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => 'a:0:{}',
            'last_activity' => time(),
        ]);

        $this->actingAs($admin)
            ->post(route('user-management.reset-password', $karyawan), [
                'password' => 'ResetPass123',
                'password_confirmation' => 'ResetPass123',
            ])
            ->assertRedirect(route('user-management.index'))
            ->assertSessionHas('success');

        $this->assertTrue(Hash::check('ResetPass123', $karyawan->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['user_id' => $karyawan->id]);
        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $admin->id,
            'action' => 'user_password_reset',
        ]);
    }

    public function test_admin_can_change_user_role_and_cannot_change_own_role(): void
    {
        $admin = $this->createAdmin();
        $karyawan = $this->createKaryawan('JKT');

        // Self role change blocked
        $this->actingAs($admin)
            ->post(route('user-management.role', $admin), ['role' => 'user', 'org_code' => 'JKT'])
            ->assertRedirect(route('user-management.index'))
            ->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->isAdmin());

        // Promote karyawan -> admin (clears org_code)
        $this->actingAs($admin)
            ->post(route('user-management.role', $karyawan), ['role' => 'admin'])
            ->assertRedirect(route('user-management.index'))
            ->assertSessionHas('success');
        $this->assertTrue($karyawan->fresh()->isAdmin());
        $this->assertNull($karyawan->fresh()->org_code);

        // Demote admin -> karyawan requires org_code
        $this->actingAs($admin)
            ->post(route('user-management.role', $karyawan), ['role' => 'user', 'org_code' => ''])
            ->assertSessionHasErrors('org_code');

        $this->actingAs($admin)
            ->post(route('user-management.role', $karyawan), ['role' => 'user', 'org_code' => 'SBY'])
            ->assertRedirect(route('user-management.index'));
        $this->assertFalse($karyawan->fresh()->isAdmin());
        $this->assertSame('SBY', $karyawan->fresh()->org_code);
    }

    public function test_deactivating_user_purges_their_database_sessions(): void
    {
        $admin = $this->createAdmin();
        $karyawan = $this->createKaryawan('JKT');

        DB::table('sessions')->insert([
            'id' => 'sess-deactivate-1',
            'user_id' => $karyawan->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => 'a:0:{}',
            'last_activity' => time(),
        ]);

        $this->actingAs($admin)
            ->post(route('user-management.deactivate', $karyawan))
            ->assertRedirect(route('user-management.index'));

        $this->assertDatabaseMissing('sessions', ['user_id' => $karyawan->id]);
    }
}
