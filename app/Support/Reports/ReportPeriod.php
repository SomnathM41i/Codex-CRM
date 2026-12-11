<?php

namespace App\Support\Reports;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A range of whole days in the organization's timezone, with the matching UTC bounds for
 * queries: start <= t < end.
 */
final class ReportPeriod
{
    public function __construct(
        public readonly string $fromDate,
        public readonly string $toDate,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
    ) {}

    public static function days(string $fromDate, string $toDate, string $timezone): self
    {
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $fromDate, $timezone);
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $toDate, $timezone);
        assert($from instanceof CarbonImmutable && $to instanceof CarbonImmutable);

        return new self($from->format('Y-m-d'), $to->format('Y-m-d'), $from->utc(), $to->addDay()->utc());
    }

    public static function today(string $timezone, ?CarbonInterface $now = null): self
    {
        $day = CarbonImmutable::instance($now ?? now())->setTimezone($timezone)->format('Y-m-d');

        return self::days($day, $day, $timezone);
    }

    public static function monthToDate(string $timezone, ?CarbonInterface $now = null): self
    {
        $local = CarbonImmutable::instance($now ?? now())->setTimezone($timezone);

        return self::days($local->startOfMonth()->format('Y-m-d'), $local->format('Y-m-d'), $timezone);
    }
}
