<?php

declare(strict_types=1);

namespace Cosiana\Domain\Entities;

use Cosiana\Domain\ValueObjects\Money;

final class RoomType
{
    private ?int $id;
    private int $propertyId;
    private string $name;
    private Money $basePrice;
    private ?\DateTimeImmutable $createdAt;
    private ?\DateTimeImmutable $updatedAt;

    public function __construct(
        int $propertyId,
        string $name,
        Money $basePrice,
        ?int $id = null,
        ?\DateTimeImmutable $createdAt = null,
        ?\DateTimeImmutable $updatedAt = null
    ) {
        if ($propertyId <= 0) {
            throw new \InvalidArgumentException('Property ID must be positive.');
        }

        if (trim($name) === '') {
            throw new \InvalidArgumentException('Room type name cannot be empty.');
        }

        if ($basePrice->isZero()) {
            throw new \InvalidArgumentException('Base price must be greater than zero.');
        }

        $this->propertyId = $propertyId;
        $this->name = trim($name);
        $this->basePrice = $basePrice;
        $this->id = $id;
        $this->createdAt = $createdAt;
        $this->updatedAt = $updatedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPropertyId(): int
    {
        return $this->propertyId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getBasePrice(): Money
    {
        return $this->basePrice;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @return array{property_id: int, name: string, base_price: int}
     */
    public function toArray(): array
    {
        return [
            'property_id' => $this->propertyId,
            'name'        => $this->name,
            'base_price'  => $this->basePrice->amount,
        ];
    }
}
