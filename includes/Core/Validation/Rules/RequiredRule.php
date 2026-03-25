<?php

declare(strict_types=1);

namespace Cosiana\Core\Validation\Rules;

class RequiredRule implements RuleInterface
{
    public function passes(string $field, mixed $value, array $data): bool
    {
        if ($value === null) {
            return false;
        }
        if (is_string($value) && trim($value) === '') {
            return false;
        }
        return true;
    }

    public function message(string $field): string
    {
        return sprintf(__('The %s field is required.', 'cosiana-rental'), $field);
    }
}
