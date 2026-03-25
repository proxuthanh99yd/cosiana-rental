<?php

declare(strict_types=1);

namespace Cosiana\UseCases;

use Cosiana\Services\ReservationService;

class ReservationManager extends UseCase
{
    public function __construct(
        \Cosiana\Core\Database\TransactionManager $tx,
        \Cosiana\Services\AuditLogService $audit,
        private readonly ReservationService $service,
    ) {
        parent::__construct($tx, $audit);
    }

    /**
     * Create a new reservation.
     *
     * @param array<string, mixed> $data
     * @return int The new reservation ID.
     */
    public function create(array $data): int
    {
        return $this->transactional(function () use ($data): int {
            $id = $this->service->create($data);

            $this->auditWrite('created', 'reservation', $id, null, $data);

            return $id;
        });
    }

    /**
     * Confirm a pending reservation.
     */
    public function confirm(int $id): void
    {
        $this->transactional(function () use ($id): void {
            $this->service->confirm($id);
        });
    }

    /**
     * Cancel a reservation.
     */
    public function cancel(int $id): void
    {
        $this->transactional(function () use ($id): void {
            $this->service->cancel($id);
        });
    }

    /**
     * Update an existing reservation.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $this->service->update($id, $data);
    }

    /**
     * Delete a reservation.
     */
    public function delete(int $id): void
    {
        $this->service->delete($id);
    }
}
