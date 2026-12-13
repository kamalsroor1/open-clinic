<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Clinic clock. Data is stored in UTC; the clinic lives in Africa/Cairo.
 * When DEMO_TODAY is set, "today" is that date (the clock time stays real),
 * so the screens match the seeded data and the numbers in demo-facts.json.
 * DEMO_TIME (HH:MM, optional) also pins the clock time, for filming: the seed treats
 * everything before 13:00 of DEMO_TODAY as already happened, so 12:50 fits it.
 */
class Clinic
{
    public static function tz(): string
    {
        return config('clinic.timezone');
    }

    public static function now(): CarbonImmutable
    {
        $now = CarbonImmutable::now(self::tz());
        $demo = config('clinic.demo_today');

        if ($demo) {
            $d = CarbonImmutable::parse($demo, self::tz());
            $now = $now->setDate($d->year, $d->month, $d->day);
        }

        $time = config('clinic.demo_time');
        if ($demo && $time && preg_match('/^(\d{1,2}):(\d{2})$/', $time, $m)) {
            $now = $now->setTime((int) $m[1], (int) $m[2], $now->second);
        }

        return $now;
    }

    public static function today(): CarbonImmutable
    {
        return self::now()->startOfDay();
    }

    /** A Cairo calendar date -> [start, end) in UTC. */
    public static function dayRangeUtc(CarbonImmutable $cairoDate): array
    {
        $start = $cairoDate->setTimezone(self::tz())->startOfDay();

        return [$start->utc(), $start->addDay()->utc()];
    }

    public static function local(?\DateTimeInterface $utc): ?CarbonImmutable
    {
        return $utc ? CarbonImmutable::instance($utc)->setTimezone(self::tz()) : null;
    }
}
