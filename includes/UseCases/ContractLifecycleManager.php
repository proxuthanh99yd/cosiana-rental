<?php

declare(strict_types=1);

namespace Cosiana\UseCases;

use Cosiana\Core\Events\EventDispatcherInterface;
use Cosiana\Domain\Policies\ContractPolicy;
use Cosiana\Domain\Policies\UnitAvailabilityPolicy;
use Cosiana\Events\ContractCreated;
use Cosiana\Events\ContractExpired;
use Cosiana\Events\ContractTerminated;
use Cosiana\Events\ContractUnitChanged;
use Cosiana\Services\ContractService;
use Cosiana\Services\InvoiceService;
use Cosiana\Services\TransferService;
use Cosiana\Repositories\UnitRepository;

class ContractLifecycleManager extends UseCase
{
    public function __construct(
        \Cosiana\Core\Database\TransactionManager $tx,
        \Cosiana\Services\AuditLogService $audit,
        private readonly ContractService $service,
        private readonly TransferService $transferService,
        private readonly InvoiceService $invoiceService,
        private readonly UnitRepository $unitRepo,
        private readonly ContractPolicy $policy,
        private readonly UnitAvailabilityPolicy $availabilityPolicy,
        private readonly EventDispatcherInterface $events,
    ) {
        parent::__construct($tx, $audit);
    }

    /**
     * Create a new contract and auto-generate a deposit invoice.
     *
     * @param array<string, mixed> $data
     * @return int The new contract ID.
     */
    public function create(array $data): int
    {
        return $this->transactional(function () use ($data): int {
            $id = $this->service->create($data);

            $contract = $this->service->findOrFail($id);

            // Auto-generate deposit invoice if deposit_amount > 0
            $depositAmount = (int) ($contract['deposit_amount'] ?? 0);
            if ($depositAmount > 0) {
                $this->invoiceService->createDepositInvoice($id, $depositAmount);
            }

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
     * Transfer/Upgrade/Downgrade: change the unit on an active contract.
     *
     * Delegates to TransferService which handles:
     *  - Validation (active contract, unit availability, no back-date)
     *  - Insert transfer record
     *  - Update contract unit_id + rent_amount
     *  - Auto-create adjustment invoice (prorate)
     *  - Ledger entry
     *
     * @param int $contractId
     * @param array<string, mixed> $data  Keys: to_unit_id, new_rent, effective_date
     * @return int The new transfer ID.
     */
    public function changeUnit(int $contractId, array $data): int
    {
        return $this->transactional(function () use ($contractId, $data): int {
            $contract = $this->service->findOrFail($contractId);

            $this->policy->assertCanTerminate($contract);

            $data['contract_id'] = $contractId;
            $data['from_unit_id'] = (int) $contract['unit_id'];

            $transferId = $this->transferService->create($data);

            $this->auditWrite('unit_changed', 'contract', $contractId, null, $data);

            $this->events->dispatchAfterCommit(
                new ContractUnitChanged(
                    $contractId,
                    (int) $contract['unit_id'],
                    (int) $data['to_unit_id'],
                    (int) ($data['new_rent'] ?? 0) - (int) $contract['rent_amount'],
                ),
            );

            return $transferId;
        });
    }

    /**
     * Terminate an active or booking contract and release the unit.
     *
     * Voids all pending/partial invoices before terminating.
     */
    public function terminate(int $id): void
    {
        $this->transactional(function () use ($id): void {
            $contract = $this->service->findOrFail($id);

            $this->policy->assertCanTerminate($contract);

            // Void all unpaid invoices before terminating
            $voidedCount = $this->invoiceService->voidPendingByContract($id);

            $this->service->terminate($id);

            $this->auditWrite('terminated', 'contract', $id, null, [
                'voided_invoices' => $voidedCount,
            ]);

            $this->events->dispatchAfterCommit(
                new ContractTerminated((int) $contract['id'], (int) $contract['unit_id']),
            );
        });
    }

    /**
     * Expire a contract past its end_date (cron-driven).
     *
     * Voids all pending/partial invoices before expiring.
     */
    public function expire(int $id): void
    {
        $this->transactional(function () use ($id): void {
            $contract = $this->service->findOrFail($id);

            $this->policy->assertCanTerminate($contract);

            $this->invoiceService->voidPendingByContract($id);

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
