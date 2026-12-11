<?php

namespace App\Services;

use App\Models\LearningSchedule;
use Carbon\CarbonImmutable;

final class ScheduleClock
{
    public const TIMEZONE = 'Asia/Jakarta';

    public static function startsAt(LearningSchedule $schedule): CarbonImmutable
    {
        return CarbonImmutable::parse($schedule->scheduled_date->format('Y-m-d').' '.$schedule->start_time,self::TIMEZONE);
    }

    public static function endsAt(LearningSchedule $schedule): CarbonImmutable
    {
        return CarbonImmutable::parse($schedule->scheduled_date->format('Y-m-d').' '.$schedule->end_time,self::TIMEZONE);
    }

    public static function opensAt(LearningSchedule $schedule): CarbonImmutable
    {
        return self::startsAt($schedule)->subMinutes(15);
    }

    public static function closesAt(LearningSchedule $schedule): CarbonImmutable
    {
        return self::startsAt($schedule)->addMinutes(15);
    }

    public static function attendanceWindow(LearningSchedule $schedule, ?CarbonImmutable $now = null): string
    {
        if ($schedule->status === 'cancelled') return 'cancelled';
        $now ??= CarbonImmutable::now(self::TIMEZONE);
        if ($now->lt(self::opensAt($schedule))) return 'not_open';
        if ($now->lte(self::closesAt($schedule))) return 'open';
        return 'closed';
    }

    public static function meetingStatus(LearningSchedule $schedule, ?CarbonImmutable $now = null): string
    {
        if ($schedule->status === 'cancelled') return 'cancelled';
        $now ??= CarbonImmutable::now(self::TIMEZONE);
        if ($now->lt(self::startsAt($schedule))) return 'upcoming';
        if ($now->lte(self::endsAt($schedule))) return 'in_progress';
        return 'completed';
    }
}
