<?php

declare(strict_types=1);

namespace Cosiana\Domain\Entities;

final class Transfer
{
    private ?int $id;
    private int $contractId;
    private int $fromUnitId;
    private int $toUnitId;
    private int $priceDiff;
    private \DateTimeImmutable $effectiveDate;
    private ?\DateTimeImmutable $createdAt;

    public function __construct(
        int $contractId,
        int $fromUnitId,
        int $toUnitId,
        int $priceDiff,
        \DateTimeImmutable $effectiveDate,
        ?int $id = null,
        ?\DateTimeImmutable $createdAt = null
    ) {
        if ($contractId <= 0) {
            throw new \InvalidArgumentException('Contract ID must be a positive integer.');
        }

        if ($fromUnitId <= 0) {
            throw new \InvalidArgumentException('From-unit ID must be a positive integer.');
        }

        if ($toUnitId <= 0) {
            throw new \InvalidArgumentException('To-unit ID must be a positive integer.');
        }

        if ($fromUnitId === $toUnitId) {
            throw new \InvalidArgumentException('From-unit and to-unit must be different units.');
        }

        $this->id            = $id;
        $this->contractId    = $contractId;
        $this->fromUnitId    = $fromUnitId;
        $this->toUnitId      = $toUnitId;
        $this->priceDiff     = $priceDiff;
        $this->effectiveDate = $effectiveDate;
        $this->createdAt     = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getContractId(): int
    {
        return $this->contractId;
    }

    public function getFromUnitId(): int
    {
        return $this->fromUnitId;
    }

    public function getToUnitId(): int
    {
        return $this->toUnitId;
    }

    public function getPriceDiff(): int
    {
        return $this->priceDiff;
    }

    public function getEffectiveDate(): \DateTimeImmutable
    {
        return $this->effectiveDate;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'contract_id'    => $this->contractId,
            'from_unit_id'   => $this->fromUnitId,
            'to_unit_id'     => $this->toUnitId,
            'price_diff'     => $this->priceDiff,
            'effective_date' => $this->effectiveDate->format('Y-m-d'),
        ];
    }
}
