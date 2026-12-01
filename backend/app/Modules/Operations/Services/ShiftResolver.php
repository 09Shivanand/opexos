<?php

namespace App\Modules\Operations\Services;

use App\Modules\Operations\Models\Shift;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Pure function: which shift was running at a given instant? Handles shifts that cross
 * midnight and daylight-saving time by working in each shift's own time zone.
 */
final class ShiftResolver
{
    /** @param iterable<Shift> $shifts */
    public static function resolve(iterable $shifts, DateTimeInterface $at): ?Shift
    {
        foreach ($shifts as $shift) {
            if (! $shift->active) {
                continue;
            }
            $local = CarbonImmutable::instance($at)->setTimezone($shift->time_zone);
            $minute = $local->hour * 60 + $local->minute;
            $start = self::minutes($shift->start_time);
            $end = self::minutes($shift->end_time);

            $inside = $start < $end
                ? $minute >= $start && $minute < $end
                : $minute >= $start || $minute < $end; // crosses midnight

            if ($inside) {
                return $shift;
            }
        }

        return null;
    }

    private static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h * 60 + $m;
    }
}
