<?php

declare(strict_types=1);

namespace Cosiana\Services;

use Cosiana\Domain\Entities\Availability;
use Cosiana\Repositories\AvailabilityRepository;
use Cosiana\Repositories\UnitRepository;

class AvailabilityService
{
    public function __construct(
        private readonly AvailabilityRepository $repository,
        private readonly UnitRepository $unitRepo,
        private readonly AuditLogService $audit
    ) {
    }

    /**
     * Check if a unit is available on a given date.
     */
    public function isAvailable(int $unitId, string $date): bool
    {
        return $this->repository->isAvailable($unitId, $date);
    }

    /**
     * Mark a date range for a unit with the given status.
     *
     * @throws \InvalidArgumentException If the unit does not exist or status is invalid.
     */
    public function markRange(int $unitId, string $startDate, string $endDate, string $status): void
    {
        $this->validateUnit($unitId);
        $this->validateStatus($status);
        $this->validateDateRange($startDate, $endDate);

        $this->repository->bulkUpsert($unitId, $startDate, $endDate, $status);

        $this->audit->log('availability_mark_range', 'availability', $unitId, null, [
            'unit_id'    => $unitId,
            'start_date' => $startDate,
            'end_date'   => $endDate,
            'status'     => $status,
        ]);
    }

    /**
     * Clear a date range (set to 'available') for a unit.
     */
    public function clearRange(int $unitId, string $startDate, string $endDate): void
    {
        $this->validateUnit($unitId);
        $this->validateDateRange($startDate, $endDate);

        $this->repository->bulkUpsert($unitId, $startDate, $endDate, 'available');

        $this->audit->log('availability_clear_range', 'availability', $unitId, null, [
            'unit_id'    => $unitId,
            'start_date' => $startDate,
            'end_date'   => $endDate,
        ]);
    }

    /**
     * Manual override for a single date.
     *
     * @throws \InvalidArgumentException If the unit does not exist or status is invalid.
     */
    public function manualOverride(int $unitId, string $date, string $status): void
    {
        $this->validateUnit($unitId);
        $this->validateStatus($status);

        $this->repository->upsert($unitId, $date, $status);

        $this->audit->log('availability_manual_override', 'availability', $unitId, null, [
            'unit_id' => $unitId,
            'date'    => $date,
            'status'  => $status,
        ]);
    }

    /**
     * Validate that a unit exists.
     *
     * @throws \InvalidArgumentException
     */
    private function validateUnit(int $unitId): void
    {
        if (!$this->unitRepo->exists($unitId)) {
            throw new \InvalidArgumentException('The selected unit does not exist.');
        }
    }

    /**
     * Validate that a status is allowed.
     *
     * @throws \InvalidArgumentException
     */
    private function validateStatus(string $status): void
    {
        if (!in_array($status, Availability::getAllowedStatuses(), true)) {
            throw new \InvalidArgumentException('Invalid availability status: ' . $status);
        }
    }

    /**
     * Validate that a date range is valid.
     *
     * @throws \InvalidArgumentException
     */
    private function validateDateRange(string $startDate, string $endDate): void
    {
        $start = \DateTimeImmutable::createFromFormat('Y-m-d', $startDate);
        $end = \DateTimeImmutable::createFromFormat('Y-m-d', $endDate);

        if ($start === false || $end === false) {
            throw new \InvalidArgumentException('Invalid date format. Expected Y-m-d.');
        }

        if ($start > $end) {
            throw new \InvalidArgumentException('Start date must be before or equal to end date.');
        }
    }
}
