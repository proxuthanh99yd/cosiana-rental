<?php

declare(strict_types=1);

namespace Cosiana\Core\Helpers;

use Cosiana\Domain\ValueObjects\Money;

final class MoneyHelper
{
    public static function format(Money $money): string
    {
        return $money->format();
    }

    public static function formatCompact(Money $money): string
    {
        $amount = $money->amount;
        if ($amount >= 1_000_000_000) {
            return number_format($amount / 1_000_000_000, 1, ',', '.') . ' tỷ';
        }
        if ($amount >= 1_000_000) {
            return number_format($amount / 1_000_000, 1, ',', '.') . ' triệu';
        }
        return $money->format();
    }

    public static function fromInput(int|string $value): Money
    {
        if (is_string($value)) {
            $value = (int) str_replace(['.', ' ', ','], '', $value);
        }
        return new Money($value);
    }
}
