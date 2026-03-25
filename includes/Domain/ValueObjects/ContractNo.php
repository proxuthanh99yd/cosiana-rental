<?php

declare(strict_types=1);

namespace Cosiana\Domain\ValueObjects;

use InvalidArgumentException;

final class ContractNo
{
    private const PATTERN = '/^CSN-\d{4}-\d{4}$/';

    public readonly string $value;

    public function __construct(string $value)
    {
        if (preg_match(self::PATTERN, $value) !== 1) {
            throw new InvalidArgumentException(
                sprintf(
                    'Invalid contract number format: "%s". Expected pattern: CSN-YYYY-NNNN.',
                    $value
                )
            );
        }

        $this->value = $value;
    }

    public static function generate(int $year, int $sequence): self
    {
        return new self(
            sprintf('CSN-%04d-%04d', $year, $sequence)
        );
    }

    public function year(): int
    {
        return (int) substr($this->value, 4, 4);
    }

    public function sequence(): int
    {
        return (int) substr($this->value, 9, 4);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
