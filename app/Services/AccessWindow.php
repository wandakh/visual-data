<?php

namespace App\Services;

use App\Models\OvertimeRequest;
use App\Models\User;
use Carbon\Carbon;

class AccessWindow
{
    public function workStartToday(?Carbon $at = null): Carbon
    {
        $now = ($at ?? now())->copy();

        return $now->setTime(
            (int) config('access.work_start_hour', 7),
            (int) config('access.work_start_minute', 0),
            0
        );
    }

    public function workEndToday(?Carbon $at = null): Carbon
    {
        $now = ($at ?? now())->copy();

        return $now->setTime(
            (int) config('access.work_end_hour', 18),
            (int) config('access.work_end_minute', 0),
            0
        );
    }

    public function isWithinWorkingHours(?Carbon $at = null): bool
    {
        $now = $at ?? now();

        return $now->between(
            $this->workStartToday($now),
            $this->workEndToday($now)
        );
    }

    public function workingHoursLabel(): string
    {
        return sprintf(
            '%02d:%02d–%02d:%02d',
            (int) config('access.work_start_hour', 7),
            (int) config('access.work_start_minute', 0),
            (int) config('access.work_end_hour', 18),
            (int) config('access.work_end_minute', 0),
        );
    }

    public function activeOvertimeFor(User $user): ?OvertimeRequest
    {
        return OvertimeRequest::activeFor($user);
    }

    public function canAccessNow(User $user, ?Carbon $at = null): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $this->isWithinWorkingHours($at) || $this->activeOvertimeFor($user) !== null;
    }

    public function deadlineFor(User $user, ?Carbon $at = null): ?Carbon
    {
        if ($user->isAdmin()) {
            return null;
        }

        $now = $at ?? now();
        $overtime = $this->activeOvertimeFor($user);
        $deadline = $overtime ? $overtime->granted_until : $this->workEndToday($now);

        return $now->lt($deadline) ? $deadline : null;
    }

    public function warningThresholdSeconds(): int
    {
        return max(60, (int) config('access.warning_before_minutes', 10) * 60);
    }
}
