<?php

declare(strict_types=1);

namespace Cosiana\Domain\ValueObjects;

enum PeriodType: string
{
    case Week = 'week';
    case Month = 'month';
    case Quarter = 'quarter';
    case HalfYear = 'half_year';
    case Year = 'year';

    public function label(): string
    {
        return match ($this) {
            self::Week => __('Week', 'cosiana-rental'),
            self::Month => __('Month', 'cosiana-rental'),
            self::Quarter => __('Quarter', 'cosiana-rental'),
            self::HalfYear => __('Half Year', 'cosiana-rental'),
            self::Year => __('Year', 'cosiana-rental'),
        };
    }

    public function months(): int
    {
        return match ($this) {
            self::Week => 0,
            self::Month => 1,
            self::Quarter => 3,
            self::HalfYear => 6,
            self::Year => 12,
        };
    }
}
