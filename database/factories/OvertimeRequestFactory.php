<?php

namespace Database\Factories;

use App\Models\OvertimeRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OvertimeRequest>
 */
class OvertimeRequestFactory extends Factory
{
    protected $model = OvertimeRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $durationMinutes = 120;

        return [
            'user_id' => User::factory(),
            'reason' => 'Menyelesaikan rekap laporan bulanan',
            'duration_minutes' => $durationMinutes,
            'granted_until' => now()->addMinutes($durationMinutes),
        ];
    }

    public function forUser(User $user): static
    {
        return $this->state(fn () => ['user_id' => $user->id]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'granted_until' => now()->subMinutes(15),
        ]);
    }
}
