<?php

declare(strict_types=1);

namespace Cosiana\UseCases;

use Cosiana\Services\AvailabilityService;

class AvailabilityManager extends UseCase
{
    public function __construct(
        \Cosiana\Core\Database\TransactionManager $tx,
        \Cosiana\Services\AuditLogService $audit,
        private readonly AvailabilityService $service,
    ) {
        parent::__construct($tx, $audit);
    }

    /**
     * Mark a date range for a unit with the given status.
     */
    public function markRange(int $unitId, string $startDate, string $endDate, string $status): void
    {
        $this->service->markRange($unitId, $startDate, $endDate, $status);
    }

    /**
     * Clear a date range (set to 'available') for a unit.
     */
    public function clearRange(int $unitId, string $startDate, string $endDate): void
    {
        $this->service->clearRange($unitId, $startDate, $endDate);
    }

    /**
     * Manual override for a single date.
     */
    public function manualOverride(int $unitId, string $date, string $status): void
    {
        $this->service->manualOverride($unitId, $date, $status);
    }
}
