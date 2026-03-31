<?php

declare(strict_types=1);

namespace Cosiana\Core\Validation\Rules;

use DateTimeImmutable;

class NotInPastRule implements RuleInterface
{
    public function passes(string $field, mixed $value, array $data): bool
    {
        if ($value === null || $value === '') {
            return true; // Let RequiredRule handle empty values.
        }

        try {
            $date = new DateTimeImmutable((string) $value);
            $today = new DateTimeImmutable(wp_date('Y-m-d'));

            return $date >= $today;
        } catch (\Exception) {
            return false;
        }
    }

    public function message(string $field): string
    {
        return __('The date cannot be in the past.', 'cosiana-rental');
    }
}
