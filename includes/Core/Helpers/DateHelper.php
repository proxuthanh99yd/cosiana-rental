<?php

declare(strict_types=1);

namespace Cosiana\Core\Helpers;

use Cosiana\Domain\ValueObjects\DateRange;
use Cosiana\Domain\ValueObjects\PeriodType;
use DateTimeImmutable;

final class DateHelper
{
    public static function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today', wp_timezone());
    }

    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', wp_timezone());
    }

    public static function format(DateTimeImmutable $date, string $format = 'd/m/Y'): string
    {
        return $date->format($format);
    }

    public static function periodToDateRange(
        DateTimeImmutable $start,
        PeriodType $period,
        int $count = 1
    ): DateRange {
        $months = $period->months() * $count;
        if ($months === 0) {
            $days = 7 * $count;
            $end = $start->modify("+{$days} days");
        } else {
            $end = $start->modify("+{$months} months");
        }

        return new DateRange($start, $end);
    }

    public static function diffInDays(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return (int) $from->diff($to)->days;
    }

    public static function fromString(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, wp_timezone());
    }
}
