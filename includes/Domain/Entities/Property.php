<?php

declare(strict_types=1);

namespace Cosiana\Domain\Entities;

final class Property
{
    private ?int $id;
    private string $name;
    private ?string $address;
    private ?\DateTimeImmutable $createdAt;
    private ?\DateTimeImmutable $updatedAt;

    public function __construct(
        string $name,
        ?string $address = null,
        ?int $id = null,
        ?\DateTimeImmutable $createdAt = null,
        ?\DateTimeImmutable $updatedAt = null
    ) {
        if (trim($name) === '') {
            throw new \InvalidArgumentException('Property name cannot be empty.');
        }

        $this->name = trim($name);
        $this->address = $address;
        $this->id = $id;
        $this->createdAt = $createdAt;
        $this->updatedAt = $updatedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getAddress(): ?string
    {
        return $this->address;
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
     * @return array{name: string, address: string|null}
     */
    public function toArray(): array
    {
        return [
            'name'    => $this->name,
            'address' => $this->address,
        ];
    }
}
