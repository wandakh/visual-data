<?php

namespace Tests\Feature;

use App\Models\SalesRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrashAndRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_delete_requires_valid_reason_and_detail_when_lainnya(): void
    {
        $admin = $this->createAdmin();
        $record = SalesRecord::factory()->create();

        $this->actingAs($admin)
            ->post("/delete/{$record->id}", ['reason' => 'invalid'])
            ->assertSessionHasErrors('reason');

        $this->actingAs($admin)
            ->post("/delete/{$record->id}", ['reason' => 'lainnya', 'reason_detail' => ''])
            ->assertSessionHasErrors('reason_detail');

        $this->assertNotSoftDeleted('databases', ['id' => $record->id]);
    }

    public function test_admin_can_soft_delete_and_restore_within_24_hours(): void
    {
        $admin = $this->createAdmin();
        $record = SalesRecord::factory()->forCustomer('PT Restore Uji')->create();

        $this->actingAs($admin)
            ->post("/delete/{$record->id}", ['reason' => 'salah_ketik'])
            ->assertRedirect(route('database'))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('databases', [
            'id' => $record->id,
            'deleted_reason' => 'salah_ketik',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'deleted',
            'subject_id' => $record->id,
            'user_id' => $admin->id,
        ]);

        // Restore within 24 hours
        $this->actingAs($admin)
            ->post("/database/{$record->id}/restore")
            ->assertRedirect(route('database.trash'))
            ->assertSessionHas('success');

        $this->assertNotSoftDeleted('databases', ['id' => $record->id]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'restored',
            'subject_id' => $record->id,
            'user_id' => $admin->id,
        ]);
    }

    public function test_expired_trash_cannot_be_restored_and_is_purged_on_trash_visit(): void
    {
        $admin = $this->createAdmin();
        $expired = SalesRecord::factory()->deleted('data_duplikat', now()->subHours(25))->create();
        $fresh = SalesRecord::factory()->deleted('salah_ketik', now()->subHours(2))->create();

        // Direct restore after 24h is rejected
        $this->actingAs($admin)
            ->post("/database/{$expired->id}/restore")
            ->assertRedirect(route('database.trash'))
            ->assertSessionHas('error');

        $this->assertSoftDeleted('databases', ['id' => $expired->id]);

        // Visiting trash purges expired (>24h) but keeps fresh (<24h)
        $this->actingAs($admin)->get('/database/trash?show_all=1')->assertOk();

        $this->assertDatabaseMissing('databases', ['id' => $expired->id]);
        $this->assertSoftDeleted('databases', ['id' => $fresh->id]);
    }

    public function test_karyawan_cannot_delete_or_restore_records(): void
    {
        $this->travelToWorkingHours();

        $karyawan = $this->createKaryawan('JKT');
        $record = SalesRecord::factory()->forOrg('JKT')->create();

        $this->actingAs($karyawan)
            ->post("/delete/{$record->id}", ['reason' => 'salah_ketik'])
            ->assertForbidden();

        $this->actingAs($karyawan)
            ->post("/database/{$record->id}/restore")
            ->assertForbidden();
    }
}
