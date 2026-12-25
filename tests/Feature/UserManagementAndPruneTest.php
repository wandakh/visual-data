<?php

namespace Tests\Feature;

use App\Models\SalesRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementAndPruneTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_management_actions_are_recorded_in_audit_log(): void
    {
        $admin = $this->createAdmin();

        // Create user (including Indonesian name with title/period)
        $this->actingAs($admin)
            ->post(route('user-management.store'), [
                'name' => 'M. Ridwan',
                'email' => 'Ridwan@Kisel.Test',
                'password' => 'Password123',
                'password_confirmation' => 'Password123',
                'role' => 'user',
                'org_code' => 'JKT',
            ])
            ->assertRedirect(route('user-management.index'));

        $created = User::where('email', 'ridwan@kisel.test')->firstOrFail();
        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $admin->id,
            'action' => 'user_created',
        ]);

        // Update org_code
        $this->actingAs($admin)
            ->post(route('user-management.org-code', $created), ['org_code' => 'BDG'])
            ->assertRedirect(route('user-management.index'));
        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $admin->id,
            'action' => 'user_org_updated',
        ]);

        // Deactivate & reactivate
        $this->actingAs($admin)
            ->post(route('user-management.deactivate', $created))
            ->assertRedirect(route('user-management.index'));
        $this->assertSoftDeleted('users', ['id' => $created->id]);
        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $admin->id,
            'action' => 'user_deactivated',
        ]);

        $this->actingAs($admin)
            ->post(route('user-management.reactivate', $created->id))
            ->assertRedirect(route('user-management.index'));
        $this->assertNotSoftDeleted('users', ['id' => $created->id]);
        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $admin->id,
            'action' => 'user_reactivated',
        ]);
    }

    public function test_model_prune_command_permanently_deletes_expired_trash_and_logs_it(): void
    {
        $expired = SalesRecord::factory()->deleted('data_duplikat', now()->subHours(26))->create();
        $recent = SalesRecord::factory()->deleted('salah_ketik', now()->subHours(5))->create();

        $this->artisan('model:prune', ['--model' => [SalesRecord::class]])
            ->assertSuccessful();

        $this->assertDatabaseMissing('databases', ['id' => $expired->id]);
        $this->assertSoftDeleted('databases', ['id' => $recent->id]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'deleted',
            'subject_id' => $expired->id,
        ]);
    }
}
