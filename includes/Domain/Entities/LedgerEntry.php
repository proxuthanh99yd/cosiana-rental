<?php

declare(strict_types=1);

namespace Cosiana\Domain\Entities;

use Cosiana\Domain\ValueObjects\Money;

final class LedgerEntry
{
    private const ALLOWED_ENTRY_TYPES = ['debit', 'credit'];

    private ?int $id;
    private string $entityType;
    private int $entityId;
    private string $entryType;
    private Money $amount;
    private ?string $description;
    private ?\DateTimeImmutable $createdAt;

    public function __construct(
        string $entityType,
        int $entityId,
        string $entryType,
        Money $amount,
        ?string $description = null,
        ?int $id = null,
        ?\DateTimeImmutable $createdAt = null
    ) {
        if (trim($entityType) === '') {
            throw new \InvalidArgumentException('Entity type cannot be empty.');
        }

        if ($entityId <= 0) {
            throw new \InvalidArgumentException('Entity ID must be positive.');
        }

        if (!in_array($entryType, self::ALLOWED_ENTRY_TYPES, true)) {
            throw new \InvalidArgumentException('Entry type must be debit or credit.');
        }

        if ($amount->isZero()) {
            throw new \InvalidArgumentException('Ledger amount cannot be zero.');
        }

        $this->entityType = trim($entityType);
        $this->entityId = $entityId;
        $this->entryType = $entryType;
        $this->amount = $amount;
        $this->description = $description;
        $this->id = $id;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEntityType(): string
    {
        return $this->entityType;
    }

    public function getEntityId(): int
    {
        return $this->entityId;
    }

    public function getEntryType(): string
    {
        return $this->entryType;
    }

    public function getAmount(): Money
    {
        return $this->amount;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @return array{entity_type: string, entity_id: int, entry_type: string, amount: int, description: string|null}
     */
    public function toArray(): array
    {
        return [
            'entity_type' => $this->entityType,
            'entity_id'   => $this->entityId,
            'entry_type'  => $this->entryType,
            'amount'      => $this->amount->amount,
            'description' => $this->description,
        ];
    }
}
