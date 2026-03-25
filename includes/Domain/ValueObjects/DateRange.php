<?php

declare(strict_types=1);

namespace Cosiana\Domain\ValueObjects;

use DateTimeImmutable;
use InvalidArgumentException;

final class DateRange
{
    public readonly DateTimeImmutable $start;
    public readonly DateTimeImmutable $end;

    public function __construct(DateTimeImmutable $start, DateTimeImmutable $end)
    {
        if ($start >= $end) {
            throw new InvalidArgumentException(
                sprintf(
                    'Start date (%s) must be before end date (%s).',
                    $start->format('Y-m-d'),
                    $end->format('Y-m-d')
                )
            );
        }

        $this->start = $start;
        $this->end = $end;
    }

    public static function fromStrings(string $start, string $end): self
    {
        return new self(
            new DateTimeImmutable($start),
            new DateTimeImmutable($end),
        );
    }

    public function overlaps(DateRange $other): bool
    {
        return $this->start < $other->end && $other->start < $this->end;
    }

    public function contains(DateTimeImmutable $date): bool
    {
        return $date >= $this->start && $date <= $this->end;
    }

    public function days(): int
    {
        return (int) $this->start->diff($this->end)->days;
    }

    public function months(): int
    {
        $diff = $this->start->diff($this->end);

        return ($diff->y * 12) + $diff->m;
    }

    public function equals(DateRange $other): bool
    {
        return $this->start == $other->start
            && $this->end == $other->end;
    }
}
