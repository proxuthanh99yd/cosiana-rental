<?php

declare(strict_types=1);

namespace Cosiana\UseCases;

use Cosiana\Core\Events\EventDispatcherInterface;
use Cosiana\Domain\Policies\ContractPolicy;
use Cosiana\Domain\Policies\UnitAvailabilityPolicy;
use Cosiana\Events\ContractCreated;
use Cosiana\Events\ContractExpired;
use Cosiana\Events\ContractTerminated;
use Cosiana\Services\ContractService;
use Cosiana\Repositories\UnitRepository;

class ContractLifecycleManager extends UseCase
{
    public function __construct(
        \Cosiana\Core\Database\TransactionManager $tx,
        \Cosiana\Services\AuditLogService $audit,
        private readonly ContractService $service,
        private readonly UnitRepository $unitRepo,
        private readonly ContractPolicy $policy,
        private readonly UnitAvailabilityPolicy $availabilityPolicy,
        private readonly EventDispatcherInterface $events,
    ) {
        parent::__construct($tx, $audit);
    }

    /**
     * Create a new contract and mark the unit as occupied.
     *
     * @param array<string, mixed> $data
     * @return int The new contract ID.
     */
    public function create(array $data): int
    {
        return $this->transactional(function () use ($data): int {
            $id = $this->service->create($data);

            $contract = $this->service->findOrFail($id);

            $this->auditWrite('created', 'contract', $id, null, $data);

            $this->events->dispatchAfterCommit(
                new ContractCreated(
                    $id,
                    (string) $contract['contract_no'],
                    (int) $contract['tenant_id'],
                    (int) $contract['unit_id'],
                ),
            );

            return $id;
        });
    }

    /**
     * Update editable fields on an existing contract.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $this->transactional(function () use ($id, $data): void {
            $this->service->update($id, $data);

            $this->auditWrite('updated', 'contract', $id, null, $data);
        });
    }

    /**
     * Terminate an active contract and release the unit.
     */
    public function terminate(int $id): void
    {
        $this->transactional(function () use ($id): void {
            $contract = $this->service->findOrFail($id);

            $this->policy->assertCanTerminate($contract);

            $this->service->terminate($id);

            $this->events->dispatchAfterCommit(
                new ContractTerminated((int) $contract['id'], (int) $contract['unit_id']),
            );
        });
    }

    /**
     * Expire a contract past its end_date (cron-driven).
     */
    public function expire(int $id): void
    {
        $this->transactional(function () use ($id): void {
            $contract = $this->service->findOrFail($id);

            $this->policy->assertCanTerminate($contract);

            $this->service->terminate($id);

            $this->events->dispatchAfterCommit(
                new ContractExpired(
                    (int) $contract['id'],
                    (int) $contract['unit_id'],
                    (string) $contract['end_date'],
                ),
            );
        });
    }

    /**
     * Delete a non-active contract.
     */
    public function delete(int $id): void
    {
        $contract = $this->service->findOrFail($id);

        $this->policy->assertCanDelete($contract);

        $this->service->delete($id);
    }
}
