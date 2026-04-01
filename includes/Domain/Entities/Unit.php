<?php

declare(strict_types=1);

namespace Cosiana\Domain\Entities;

final class Unit
{
    private ?int $id;
    private int $roomTypeId;
    private string $code;
    private ?\DateTimeImmutable $createdAt;
    private ?\DateTimeImmutable $updatedAt;

    public function __construct(
        int $roomTypeId,
        string $code,
        ?int $id = null,
        ?\DateTimeImmutable $createdAt = null,
        ?\DateTimeImmutable $updatedAt = null
    ) {
        if ($roomTypeId <= 0) {
            throw new \InvalidArgumentException('Room type ID must be positive.');
        }

        if (trim($code) === '') {
            throw new \InvalidArgumentException('Unit code cannot be empty.');
        }

        $this->roomTypeId = $roomTypeId;
        $this->code = trim($code);
        $this->id = $id;
        $this->createdAt = $createdAt;
        $this->updatedAt = $updatedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRoomTypeId(): int
    {
        return $this->roomTypeId;
    }

    public function getCode(): string
    {
        return $this->code;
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
     * @return array{room_type_id: int, code: string}
     */
    public function toArray(): array
    {
        return [
            'room_type_id' => $this->roomTypeId,
            'code'         => $this->code,
        ];
    }
}
