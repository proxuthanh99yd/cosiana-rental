<?php

declare(strict_types=1);

namespace Cosiana\Domain\Entities;

use Cosiana\Domain\ValueObjects\DateRange;
use Cosiana\Domain\ValueObjects\Money;

class Reservation
{
    private ?int $id;
    private int $unitId;
    private int $tenantId;
    private DateRange $period;
    private Money $depositAmount;
    private string $status;
    private ?\DateTimeImmutable $holdingExpiresAt;
    private ?\DateTimeImmutable $createdAt;
    private ?\DateTimeImmutable $updatedAt;

    public function __construct(
        int $unitId,
        int $tenantId,
        DateRange $period,
        Money $depositAmount,
        string $status = 'pending',
        ?\DateTimeImmutable $holdingExpiresAt = null,
        ?int $id = null,
        ?\DateTimeImmutable $createdAt = null,
        ?\DateTimeImmutable $updatedAt = null
    ) {
        if ($unitId <= 0) {
            throw new \InvalidArgumentException('Unit ID must be positive.');
        }
        if ($tenantId <= 0) {
            throw new \InvalidArgumentException('Tenant ID must be positive.');
        }
        if (!in_array($status, ['pending', 'confirmed', 'expired', 'cancelled'], true)) {
            throw new \InvalidArgumentException(sprintf('Invalid reservation status: %s', $status));
        }

        $this->id = $id;
        $this->unitId = $unitId;
        $this->tenantId = $tenantId;
        $this->period = $period;
        $this->depositAmount = $depositAmount;
        $this->status = $status;
        $this->holdingExpiresAt = $holdingExpiresAt;
        $this->createdAt = $createdAt;
        $this->updatedAt = $updatedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUnitId(): int
    {
        return $this->unitId;
    }

    public function getTenantId(): int
    {
        return $this->tenantId;
    }

    public function getPeriod(): DateRange
    {
        return $this->period;
    }

    public function getDepositAmount(): Money
    {
        return $this->depositAmount;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getHoldingExpiresAt(): ?\DateTimeImmutable
    {
        return $this->holdingExpiresAt;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function confirm(): void
    {
        if ($this->status !== 'pending') {
            throw new \LogicException('Only pending reservations can be confirmed.');
        }
        $this->status = 'confirmed';
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function cancel(): void
    {
        if ($this->status === 'cancelled') {
            throw new \LogicException('Reservation is already cancelled.');
        }
        if ($this->status === 'expired') {
            throw new \LogicException('Cannot cancel an expired reservation.');
        }
        $this->status = 'cancelled';
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function expire(): void
    {
        if ($this->status !== 'pending') {
            throw new \LogicException('Only pending reservations can expire.');
        }
        $this->status = 'expired';
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isHoldingExpired(): bool
    {
        if ($this->holdingExpiresAt === null) {
            return false;
        }
        return new \DateTimeImmutable() > $this->holdingExpiresAt;
    }
}
