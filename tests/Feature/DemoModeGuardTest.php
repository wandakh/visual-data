<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoModeGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_shows_demo_presets_only_when_demo_mode_is_enabled(): void
    {
        config(['app.demo_mode' => false]);
        $this->get('/sesi')
            ->assertOk()
            ->assertDontSee('Mode Demo Portofolio')
            ->assertDontSee('admin@visualdata.test');

        config(['app.demo_mode' => true]);
        $this->get('/sesi')
            ->assertOk()
            ->assertSee('Mode Demo Portofolio')
            ->assertSee('admin@visualdata.test')
            ->assertSee('karyawan.jkt@visualdata.test')
            ->assertSee('karyawan.bdg@visualdata.test');
    }

    public function test_demo_mode_protects_seeded_demo_accounts_from_lockout_mutations(): void
    {
        config(['app.demo_mode' => true]);
        $this->seed(DemoSeeder::class);

        $admin = User::where('email', 'admin@visualdata.test')->firstOrFail();
        $karyawanJkt = User::where('email', 'karyawan.jkt@visualdata.test')->firstOrFail();

        // Admin cannot change own demo password or email
        $this->actingAs($admin)
            ->post(route('profile.password'), [
                'current_password' => 'Password123',
                'password' => 'NewSecret123',
                'password_confirmation' => 'NewSecret123',
            ])
            ->assertRedirect(route('profile'))
            ->assertSessionHas('error');
        $this->assertTrue(Hash::check('Password123', $admin->fresh()->password));

        $this->actingAs($admin)
            ->post(route('update_profile'), [
                'name' => 'Admin Demo Edited',
                'email' => 'hijacked@visualdata.test',
            ])
            ->assertRedirect('/profile')
            ->assertSessionHas('error');
        $this->assertSame('admin@visualdata.test', $admin->fresh()->email);

        // Admin cannot reset password, deactivate, change role, or change org_code of seeded demo user
        $this->actingAs($admin)
            ->post(route('user-management.reset-password', $karyawanJkt), [
                'password' => 'LockedOut123',
                'password_confirmation' => 'LockedOut123',
            ])
            ->assertRedirect(route('user-management.index'))
            ->assertSessionHas('error');
        $this->assertTrue(Hash::check('Password123', $karyawanJkt->fresh()->password));

        $this->actingAs($admin)
            ->post(route('user-management.deactivate', $karyawanJkt))
            ->assertRedirect(route('user-management.index'))
            ->assertSessionHas('error');
        $this->assertNotSoftDeleted('users', ['id' => $karyawanJkt->id]);

        $this->actingAs($admin)
            ->post(route('user-management.role', $karyawanJkt), [
                'role' => 'admin',
            ])
            ->assertRedirect(route('user-management.index'))
            ->assertSessionHas('error');
        $this->assertTrue($karyawanJkt->fresh()->hasRole('user'));

        $this->actingAs($admin)
            ->post(route('user-management.org-code', $karyawanJkt), [
                'org_code' => 'SBY',
            ])
            ->assertRedirect(route('user-management.index'))
            ->assertSessionHas('error');
        $this->assertSame('JKT', $karyawanJkt->fresh()->org_code);

        // Non-demo user created during demo CAN still be managed normally
        $tempUser = $this->createKaryawan('SBY', ['email' => 'temp@visualdata.test']);
        $this->actingAs($admin)
            ->post(route('user-management.deactivate', $tempUser))
            ->assertRedirect(route('user-management.index'))
            ->assertSessionHas('success');
        $this->assertSoftDeleted('users', ['id' => $tempUser->id]);
    }
}
