<?php

namespace Tests\Unit;

use App\Services\AccessWindow;
use Carbon\Carbon;
use Tests\TestCase;

class AccessWindowTest extends TestCase
{
    public function test_working_hours_boundaries_and_label_follow_config(): void
    {
        config([
            'access.work_start_hour' => 8,
            'access.work_start_minute' => 30,
            'access.work_end_hour' => 17,
            'access.work_end_minute' => 15,
            'access.warning_before_minutes' => 15,
        ]);

        $window = new AccessWindow;
        $tz = config('app.timezone');

        $this->assertSame('08:30–17:15', $window->workingHoursLabel());
        $this->assertSame(900, $window->warningThresholdSeconds());

        $this->assertFalse($window->isWithinWorkingHours(Carbon::create(2026, 7, 15, 8, 29, 59, $tz)));
        $this->assertTrue($window->isWithinWorkingHours(Carbon::create(2026, 7, 15, 8, 30, 0, $tz)));
        $this->assertTrue($window->isWithinWorkingHours(Carbon::create(2026, 7, 15, 17, 15, 0, $tz)));
        $this->assertFalse($window->isWithinWorkingHours(Carbon::create(2026, 7, 15, 17, 15, 1, $tz)));
    }

    public function test_warning_threshold_enforces_minimum_sixty_seconds(): void
    {
        config(['access.warning_before_minutes' => 0]);

        $window = new AccessWindow;

        $this->assertSame(60, $window->warningThresholdSeconds());
    }
}
