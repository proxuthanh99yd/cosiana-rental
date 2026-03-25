<?php

declare(strict_types=1);

namespace Cosiana\Core\Validation\Rules;

class MaxLengthRule implements RuleInterface
{
    public function __construct(
        private readonly int $max,
    ) {
    }

    public function passes(string $field, mixed $value, array $data): bool
    {
        if ($value === null) {
            return true;
        }

        return mb_strlen((string) $value) <= $this->max;
    }

    public function message(string $field): string
    {
        return sprintf(
            __('The %s field must not exceed %d characters.', 'cosiana-rental'),
            $field,
            $this->max,
        );
    }
}
