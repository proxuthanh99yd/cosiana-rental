<?php

declare(strict_types=1);

namespace Cosiana\Domain\ValueObjects;

use InvalidArgumentException;

final class Money
{
    public readonly int $amount;
    public readonly string $currency;

    public function __construct(int $amount, string $currency = 'VND')
    {
        if ($amount < 0) {
            throw new InvalidArgumentException(
                sprintf('Money amount cannot be negative, got %d.', $amount)
            );
        }

        $this->amount = $amount;
        $this->currency = $currency;
    }

    public static function zero(string $currency = 'VND'): self
    {
        return new self(0, $currency);
    }

    public function add(Money $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount + $other->amount, $this->currency);
    }

    public function subtract(Money $other): self
    {
        $this->assertSameCurrency($other);

        $result = $this->amount - $other->amount;

        if ($result < 0) {
            throw new InvalidArgumentException(
                sprintf(
                    'Cannot subtract %d from %d: result would be negative.',
                    $other->amount,
                    $this->amount
                )
            );
        }

        return new self($result, $this->currency);
    }

    public function multiply(int|float $factor): self
    {
        return new self((int) round($this->amount * $factor), $this->currency);
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    public function greaterThan(Money $other): bool
    {
        $this->assertSameCurrency($other);

        return $this->amount > $other->amount;
    }

    public function equals(Money $other): bool
    {
        return $this->amount === $other->amount
            && $this->currency === $other->currency;
    }

    public function format(): string
    {
        return number_format($this->amount, 0, ',', '.') . ' ' . $this->currency;
    }

    private function assertSameCurrency(Money $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException(
                sprintf(
                    'Currency mismatch: cannot operate on %s and %s.',
                    $this->currency,
                    $other->currency
                )
            );
        }
    }
}
