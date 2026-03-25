<?php

declare(strict_types=1);

namespace Cosiana\Domain\Entities;

final class Availability
{
    private const ALLOWED_STATUSES = ['available', 'reserved', 'occupied'];

    private ?int $id;
    private int $unitId;
    private \DateTimeImmutable $date;
    private string $status;

    public function __construct(
        int $unitId,
        \DateTimeImmutable $date,
        string $status = 'available',
        ?int $id = null
    ) {
        if ($unitId <= 0) {
            throw new \InvalidArgumentException('Unit ID must be positive.');
        }

        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new \InvalidArgumentException('Invalid status: ' . $status);
        }

        $this->unitId = $unitId;
        $this->date = $date;
        $this->status = $status;
        $this->id = $id;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUnitId(): int
    {
        return $this->unitId;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * @return string[]
     */
    public static function getAllowedStatuses(): array
    {
        return self::ALLOWED_STATUSES;
    }

    /**
     * @return array{unit_id: int, date: string, status: string}
     */
    public function toArray(): array
    {
        return [
            'unit_id' => $this->unitId,
            'date'    => $this->date->format('Y-m-d'),
            'status'  => $this->status,
        ];
    }
}
