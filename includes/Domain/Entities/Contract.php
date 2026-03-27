<?php

declare(strict_types=1);

namespace Cosiana\Domain\Entities;

use Cosiana\Domain\ValueObjects\ContractNo;
use Cosiana\Domain\ValueObjects\DateRange;
use Cosiana\Domain\ValueObjects\Money;

class Contract
{
    private ?int $id;
    private ?int $reservationId;
    private int $unitId;
    private int $tenantId;
    private ContractNo $contractNo;
    private DateRange $leasePeriod;
    private Money $rentAmount;
    private Money $depositAmount;
    private string $status;
    private ?int $createdBy;
    private ?\DateTimeImmutable $createdAt;
    private ?\DateTimeImmutable $updatedAt;

    public function __construct(
        int $unitId,
        int $tenantId,
        ContractNo $contractNo,
        DateRange $leasePeriod,
        Money $rentAmount,
        Money $depositAmount,
        string $status = 'active',
        ?int $reservationId = null,
        ?int $createdBy = null,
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
        if ($rentAmount->isZero()) {
            throw new \InvalidArgumentException('Rent amount cannot be zero.');
        }
        if (!in_array($status, ['booking', 'active', 'terminated', 'expired'], true)) {
            throw new \InvalidArgumentException(sprintf('Invalid contract status: %s', $status));
        }

        $this->id = $id;
        $this->reservationId = $reservationId;
        $this->unitId = $unitId;
        $this->tenantId = $tenantId;
        $this->contractNo = $contractNo;
        $this->leasePeriod = $leasePeriod;
        $this->rentAmount = $rentAmount;
        $this->depositAmount = $depositAmount;
        $this->status = $status;
        $this->createdBy = $createdBy;
        $this->createdAt = $createdAt;
        $this->updatedAt = $updatedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReservationId(): ?int
    {
        return $this->reservationId;
    }

    public function getUnitId(): int
    {
        return $this->unitId;
    }

    public function getTenantId(): int
    {
        return $this->tenantId;
    }

    public function getContractNo(): ContractNo
    {
        return $this->contractNo;
    }

    public function getLeasePeriod(): DateRange
    {
        return $this->leasePeriod;
    }

    public function getRentAmount(): Money
    {
        return $this->rentAmount;
    }

    public function getDepositAmount(): Money
    {
        return $this->depositAmount;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getCreatedBy(): ?int
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function activate(): void
    {
        if ($this->status !== 'booking') {
            throw new \LogicException('Only booking contracts can be activated.');
        }
        $this->status = 'active';
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function terminate(): void
    {
        if (!in_array($this->status, ['booking', 'active'], true)) {
            throw new \LogicException('Only booking or active contracts can be terminated.');
        }
        $this->status = 'terminated';
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function expire(): void
    {
        if ($this->status !== 'active') {
            throw new \LogicException('Only active contracts can expire.');
        }
        $this->status = 'expired';
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isBooking(): bool
    {
        return $this->status === 'booking';
    }

    public function calculateTotalRent(): Money
    {
        $months = $this->leasePeriod->months();
        return $this->rentAmount->multiply($months > 0 ? $months : 1);
    }
}
