<?php

declare(strict_types=1);

namespace Cosiana\Domain\Entities;

final class Tenant
{
    private ?int $id;
    private string $name;
    private ?string $phone;
    private ?string $email;
    private ?string $idNumber;
    private ?\DateTimeImmutable $createdAt;
    private ?\DateTimeImmutable $updatedAt;

    public function __construct(
        string $name,
        ?string $phone = null,
        ?string $email = null,
        ?string $idNumber = null,
        ?int $id = null,
        ?\DateTimeImmutable $createdAt = null,
        ?\DateTimeImmutable $updatedAt = null
    ) {
        if (trim($name) === '') {
            throw new \InvalidArgumentException('Tenant name cannot be empty.');
        }

        $this->name = trim($name);
        $this->phone = $phone;
        $this->email = $email;
        $this->idNumber = $idNumber;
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

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getIdNumber(): ?string
    {
        return $this->idNumber;
    }

    /**
     * Returns the masked ID number (e.g. ****1234) or null.
     */
    public function getMaskedIdNumber(): ?string
    {
        if ($this->idNumber === null || $this->idNumber === '') {
            return null;
        }

        $length = mb_strlen($this->idNumber);

        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return str_repeat('*', $length - 4) . mb_substr($this->idNumber, -4);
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
     * @return array{name: string, phone: string|null, email: string|null, id_number: string|null}
     */
    public function toArray(): array
    {
        return [
            'name'      => $this->name,
            'phone'     => $this->phone,
            'email'     => $this->email,
            'id_number' => $this->idNumber,
        ];
    }
}
