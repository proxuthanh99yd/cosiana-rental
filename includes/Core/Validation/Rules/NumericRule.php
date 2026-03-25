<?php

declare(strict_types=1);

namespace Cosiana\Core\Validation\Rules;

class NumericRule implements RuleInterface
{
    public function __construct(
        private readonly ?int $min = null,
    ) {
    }

    public function passes(string $field, mixed $value, array $data): bool
    {
        if (!is_numeric($value)) {
            return false;
        }

        if ($this->min !== null && (float) $value < $this->min) {
            return false;
        }

        return true;
    }

    public function message(string $field): string
    {
        if ($this->min !== null) {
            return sprintf(
                __('The %s field must be a number greater than or equal to %d.', 'cosiana-rental'),
                $field,
                $this->min,
            );
        }

        return sprintf(__('The %s field must be a number.', 'cosiana-rental'), $field);
    }
}
