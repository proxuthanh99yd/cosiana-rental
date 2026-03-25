<?php

declare(strict_types=1);

namespace Cosiana\Core\Validation\Rules;

class InArrayRule implements RuleInterface
{
    /**
     * @param array<int, mixed> $allowed
     */
    public function __construct(
        private readonly array $allowed,
    ) {
    }

    public function passes(string $field, mixed $value, array $data): bool
    {
        return in_array($value, $this->allowed, true);
    }

    public function message(string $field): string
    {
        $allowedList = implode(', ', array_map('strval', $this->allowed));

        return sprintf(
            __('The %s field must be one of: %s.', 'cosiana-rental'),
            $field,
            $allowedList,
        );
    }
}
