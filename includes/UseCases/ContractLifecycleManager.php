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
     * Syncs pending invoices when deposit_amount or rent_amount changes.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $this->transactional(function () use ($id, $data): void {
            $before = $this->service->findOrFail($id);

            $this->service->update($id, $data);

            // Sync pending deposit invoice when deposit_amount changes.
            if (isset($data['deposit_amount'])) {
                $newDeposit = (int) $data['deposit_amount'];
                $oldDeposit = (int) ($before['deposit_amount'] ?? 0);
                if ($newDeposit !== $oldDeposit) {
                    $this->invoiceService->syncDepositInvoice($id, $newDeposit);
                }
            }

            // Sync pending rent invoices when rent_amount changes.
            if (isset($data['rent_amount'])) {
                $newRent = (int) $data['rent_amount'];
                $oldRent = (int) ($before['rent_amount'] ?? 0);
                if ($newRent !== $oldRent) {
                    $this->invoiceService->syncPendingRentInvoices($id, $newRent);
                }
            }

            $this->auditWrite('updated', 'contract', $id, $before, $data);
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

            $this->policy->assertCanChangeUnit($contract);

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
     * Voids all pending/partial/overdue invoices and credits deposit back
     * to refundable_amount so the tenant can be refunded.
     */
    public function terminate(int $id): void
    {
        $this->transactional(function () use ($id): void {
            $contract = $this->service->findOrFail($id);

            $this->policy->assertCanTerminate($contract);

            // Void all unpaid invoices before terminating
            $voidResult = $this->invoiceService->voidPendingByContract($id);

            // Credit deposit applied on voided invoices back to refundable_amount.
            $depositRecovered = (int) $voidResult['deposit_applied_recovered'];
            if ($depositRecovered > 0) {
                $this->service->increaseRefundable($id, $depositRecovered);
            }

            $this->service->terminate($id);

            $this->auditWrite('terminated', 'contract', $id, null, [
                'voided_invoices'    => $voidResult['count'],
                'deposit_recovered'  => $depositRecovered,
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

            $this->policy->assertCanExpire($contract);

            $voidResult = $this->invoiceService->voidPendingByContract($id);

            // Credit deposit applied on voided invoices back to refundable_amount.
            $depositRecovered = (int) $voidResult['deposit_applied_recovered'];
            if ($depositRecovered > 0) {
                $this->service->increaseRefundable($id, $depositRecovered);
            }

            $this->service->expire($id);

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
        $this->transactional(function () use ($id): void {
            $contract = $this->service->findOrFail($id);

            $this->policy->assertCanDelete($contract);

            $this->service->delete($id);
        });
    }
}
