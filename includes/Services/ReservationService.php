<?php

declare(strict_types=1);

namespace Cosiana\Services;

use Cosiana\Core\Validation\Rules\NumericRule;
use Cosiana\Core\Validation\Rules\RequiredRule;
use Cosiana\Core\Validation\Validator;
use Cosiana\Repositories\ReservationRepository;
use Cosiana\Repositories\TenantRepository;
use Cosiana\Repositories\UnitRepository;

class ReservationService
{
    public function __construct(
        private readonly ReservationRepository $repository,
        private readonly UnitRepository $unitRepo,
        private readonly TenantRepository $tenantRepo,
        private readonly AuditLogService $audit
    ) {
    }

    /**
     * Create a new reservation.
     *
     * @param array<string, mixed> $data
     * @return int The new reservation ID.
     */
    public function create(array $data): int
    {
        $validated = $this->validate($data);

        if (!$this->unitRepo->exists((int) $validated['unit_id'])) {
            throw new \InvalidArgumentException('The selected unit does not exist.');
        }

        if (!$this->tenantRepo->exists((int) $validated['tenant_id'])) {
            throw new \InvalidArgumentException('The selected tenant does not exist.');
        }

        $validated['status'] = 'pending';
        $validated['holding_expires_at'] = wp_date('Y-m-d H:i:s', time() + 48 * 3600);
        $validated['created_at'] = wp_date('Y-m-d H:i:s');

        $id = $this->repository->insert($validated);

        $this->audit->log('created', 'reservation', $id, null, $validated);

        return $id;
    }

    /**
     * Update an existing reservation.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $before = $this->repository->findOrFail($id);

        $validated = $this->validate($data);

        if (!$this->unitRepo->exists((int) $validated['unit_id'])) {
            throw new \InvalidArgumentException('The selected unit does not exist.');
        }

        if (!$this->tenantRepo->exists((int) $validated['tenant_id'])) {
            throw new \InvalidArgumentException('The selected tenant does not exist.');
        }

        $validated['updated_at'] = wp_date('Y-m-d H:i:s');

        $this->repository->update($id, $validated);

        $this->audit->log('updated', 'reservation', $id, $before, $validated);
    }

    /**
     * Confirm a pending reservation and mark the unit as reserved.
     */
    public function confirm(int $id): void
    {
        $reservation = $this->repository->findOrFail($id);

        if ($reservation['status'] !== 'pending') {
            throw new \LogicException('Only pending reservations can be confirmed.');
        }

        $this->repository->update($id, [
            'status'     => 'confirmed',
            'updated_at' => wp_date('Y-m-d H:i:s'),
        ]);

        $this->unitRepo->updateStatus((int) $reservation['unit_id'], 'reserved');

        $this->audit->log('confirmed', 'reservation', $id, $reservation);
    }

    /**
     * Cancel a reservation and mark the unit as available.
     */
    public function cancel(int $id): void
    {
        $reservation = $this->repository->findOrFail($id);

        if ($reservation['status'] === 'cancelled') {
            throw new \LogicException('Reservation is already cancelled.');
        }

        if ($reservation['status'] === 'expired') {
            throw new \LogicException('Cannot cancel an expired reservation.');
        }

        $this->repository->update($id, [
            'status'     => 'cancelled',
            'updated_at' => wp_date('Y-m-d H:i:s'),
        ]);

        $this->unitRepo->updateStatus((int) $reservation['unit_id'], 'available');

        $this->audit->log('cancelled', 'reservation', $id, $reservation);
    }

    /**
     * Delete a reservation.
     */
    public function delete(int $id): void
    {
        $before = $this->repository->findOrFail($id);

        $this->repository->delete($id);

        $this->audit->log('deleted', 'reservation', $id, $before);
    }

    /**
     * Validate reservation data.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        $validator = new Validator([
            'unit_id'        => [new RequiredRule(), new NumericRule(min: 1)],
            'tenant_id'      => [new RequiredRule(), new NumericRule(min: 1)],
            'start_date'     => [new RequiredRule()],
            'end_date'       => [new RequiredRule()],
            'deposit_amount' => [new RequiredRule(), new NumericRule(min: 0)],
        ]);

        return $validator->validate($data);
    }
}
