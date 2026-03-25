<?php

declare(strict_types=1);

namespace Cosiana\Core\Validation\Rules;

class EmailRule implements RuleInterface
{
    public function passes(string $field, mixed $value, array $data): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    public function message(string $field): string
    {
        return sprintf(__('The %s field must be a valid email address.', 'cosiana-rental'), $field);
    }
}
