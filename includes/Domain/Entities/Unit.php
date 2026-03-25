<?php

declare(strict_types=1);

namespace Cosiana\Domain\Entities;

final class Unit
{
    private ?int $id;
    private int $roomTypeId;
    private string $code;
    private string $status;
    private ?\DateTimeImmutable $createdAt;
    private ?\DateTimeImmutable $updatedAt;

    private const ALLOWED_STATUSES = ['available', 'reserved', 'occupied'];

    public function __construct(
        int $roomTypeId,
        string $code,
        string $status = 'available',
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

        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new \InvalidArgumentException('Invalid unit status: ' . $status);
        }

        $this->roomTypeId = $roomTypeId;
        $this->code = trim($code);
        $this->status = $status;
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

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function markAvailable(): void
    {
        $this->status = 'available';
    }

    public function markReserved(): void
    {
        $this->status = 'reserved';
    }

    public function markOccupied(): void
    {
        $this->status = 'occupied';
    }

    /**
     * @return array{room_type_id: int, code: string, status: string}
     */
    public function toArray(): array
    {
        return [
            'room_type_id' => $this->roomTypeId,
            'code'         => $this->code,
            'status'       => $this->status,
        ];
    }
}
