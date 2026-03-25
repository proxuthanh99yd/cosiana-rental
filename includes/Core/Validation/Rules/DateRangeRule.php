<?php

declare(strict_types=1);

namespace Cosiana\Core\Validation\Rules;

use DateTimeImmutable;

class DateRangeRule implements RuleInterface
{
    public function __construct(
        private readonly string $startField = 'start_date',
        private readonly string $endField = 'end_date'
    ) {
    }

    public function passes(string $field, mixed $value, array $data): bool
    {
        $start = $data[$this->startField] ?? null;
        $end = $data[$this->endField] ?? null;

        if ($start === null || $end === null) {
            return false;
        }

        try {
            $startDate = new DateTimeImmutable((string) $start);
            $endDate = new DateTimeImmutable((string) $end);
            return $startDate < $endDate;
        } catch (\Exception) {
            return false;
        }
    }

    public function message(string $field): string
    {
        return __('The start date must be before the end date.', 'cosiana-rental');
    }
}
