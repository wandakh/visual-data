<?php

namespace Tests;

use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function seedRoles(): void
    {
        $this->seed(RoleSeeder::class);
    }

    protected function createAdmin(array $attributes = []): User
    {
        $this->seedRoles();

        $user = User::factory()->create(array_merge([
            'org_code' => null,
        ], $attributes));

        $user->assignRole('admin');

        return $user;
    }

    protected function createKaryawan(?string $orgCode = 'JKT', array $attributes = []): User
    {
        $this->seedRoles();

        $user = User::factory()->create(array_merge([
            'org_code' => $orgCode,
        ], $attributes));

        $user->assignRole('user');

        return $user;
    }

    protected function travelToWorkingHours(int $hour = 10, int $minute = 0): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 15, $hour, $minute, 0, config('app.timezone')));
    }

    protected function travelOutsideWorkingHours(int $hour = 20, int $minute = 0): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 15, $hour, $minute, 0, config('app.timezone')));
    }
}
