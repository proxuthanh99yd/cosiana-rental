<?php

declare(strict_types=1);

namespace Cosiana\Domain\Entities;

use Cosiana\Domain\ValueObjects\Money;

final class RoomType
{
    private const ALLOWED_PRICE_TYPES = ['monthly', 'daily'];

    private ?int $id;
    private int $propertyId;
    private string $name;
    private Money $basePrice;
    private string $priceType;
    private ?\DateTimeImmutable $createdAt;
    private ?\DateTimeImmutable $updatedAt;

    public function __construct(
        int $propertyId,
        string $name,
        Money $basePrice,
        string $priceType = 'monthly',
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

        if (!in_array($priceType, self::ALLOWED_PRICE_TYPES, true)) {
            throw new \InvalidArgumentException('Invalid price type: ' . $priceType);
        }

        $this->propertyId = $propertyId;
        $this->name = trim($name);
        $this->basePrice = $basePrice;
        $this->priceType = $priceType;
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

    public function getPriceType(): string
    {
        return $this->priceType;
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
     * @return array{property_id: int, name: string, base_price: int, price_type: string}
     */
    public function toArray(): array
    {
        return [
            'property_id' => $this->propertyId,
            'name'        => $this->name,
            'base_price'  => $this->basePrice->amount,
            'price_type'  => $this->priceType,
        ];
    }
}
