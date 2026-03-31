<?php

declare(strict_types=1);

namespace Cosiana\Services;

use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Core\Validation\Rules\NumericRule;
use Cosiana\Core\Validation\Rules\RequiredRule;
use Cosiana\Core\Validation\ValidationException;
use Cosiana\Core\Validation\Validator;
use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\InvoiceRepository;

class InvoiceService
{
    public function __construct(
        private readonly InvoiceRepository $repository,
        private readonly ContractRepository $contractRepo,
        private readonly AuditLogService $audit
    ) {
    }

    /**
     * Create a new invoice.
     *
     * @param array<string, mixed> $data
     * @return int The new invoice ID.
     */
    public function create(array $data): int
    {
        $validated = $this->validateCreate($data);

        $contract = $this->contractRepo->findOrFail((int) $validated['contract_id']);

        // Type-based contract status check:
        // - deposit invoices: allowed for booking contracts
        // - rent/adjustment invoices: only for active contracts
        $type = (string) ($validated['type'] ?? 'rent');
        $contractStatus = (string) ($contract['status'] ?? '');

        if ($type === 'deposit') {
            if ($contractStatus !== 'booking') {
                throw new ValidationException([
                    'contract_id' => ['Deposit invoices can only be created for booking contracts.'],
                ]);
            }
        } else {
            if ($contractStatus !== 'active') {
                throw new ValidationException([
                    'contract_id' => ['Rent/adjustment invoices can only be created for active contracts.'],
                ]);
            }
        }

        // Date range validation
        $periodStart = (string) ($validated['period_start'] ?? '');
        $periodEnd = (string) ($validated['period_end'] ?? '');
        $dueDate = (string) ($validated['due_date'] ?? '');
        $contractStart = (string) ($contract['start_date'] ?? '');
        $contractEnd = (string) ($contract['end_date'] ?? '');

        if ($periodStart > $periodEnd) {
            throw new ValidationException([
                'period_start' => ['Period start must be on or before period end.'],
            ]);
        }

        if ($type !== 'deposit') {
            if ($periodStart < $contractStart) {
                throw new ValidationException([
                    'period_start' => [sprintf('Period start cannot be before contract start date (%s).', $contractStart)],
                ]);
            }

            if ($periodEnd > $contractEnd) {
                throw new ValidationException([
                    'period_end' => [sprintf('Period end cannot be after contract end date (%s).', $contractEnd)],
                ]);
            }
        }

        if ($dueDate < $periodStart) {
            throw new ValidationException([
                'due_date' => ['Due date cannot be before period start.'],
            ]);
        }

        // Generate invoice number with retry for concurrent collision.
        $yearMonth = date('Ym');
        $maxRetries = 3;
        $invoiceNo = '';
        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            $seq = $this->repository->getNextSequence($yearMonth);
            $invoiceNo = sprintf('INV-%s-%04d', $yearMonth, $seq);

            if ($this->repository->findByInvoiceNo($invoiceNo) === null) {
                break;
            }

            if ($attempt === $maxRetries) {
                throw new BusinessException(
                    'Unable to generate a unique invoice number. Please try again.',
                    'SEQUENCE_COLLISION',
                );
            }
        }

        $insertData = [
            'contract_id'           => (int) $validated['contract_id'],
            'invoice_no'            => $invoiceNo,
            'type'                  => $type,
            'period_start'          => $validated['period_start'],
            'period_end'            => $validated['period_end'],
            'total_amount'          => (int) $validated['total_amount'],
            'paid_amount'           => 0,
            'deposit_applied_amount' => 0,
            'due_date'              => $validated['due_date'],
            'status'                => 'pending',
            'created_at'            => wp_date('Y-m-d H:i:s'),
        ];

        $id = $this->repository->insert($insertData);

        $this->audit->log('created', 'invoice', $id, null, $insertData);

        return $id;
    }

    /**
     * Create a deposit invoice for a booking contract.
     *
     * @return int The new deposit invoice ID.
     */
    public function createDepositInvoice(int $contractId, int $amount): int
    {
        $contract = $this->contractRepo->findOrFail($contractId);
        $today = wp_date('Y-m-d');

        return $this->create([
            'contract_id'  => $contractId,
            'type'         => 'deposit',
            'period_start' => $today,
            'period_end'   => $today,
            'total_amount' => $amount,
            'due_date'     => $today,
        ]);
    }

    /**
     * Sync a pending deposit invoice when the contract's deposit_amount changes.
     *
     * Only updates invoices that have NOT received any payment yet (paid_amount == 0).
     *
     * @return bool True if a deposit invoice was updated, false otherwise.
     */
    public function syncDepositInvoice(int $contractId, int $newDepositAmount): bool
    {
        $depositInvoice = $this->repository->findDepositByContractId($contractId);

        if ($depositInvoice === null) {
            return false;
        }

        if ((string) ($depositInvoice['status'] ?? '') !== 'pending') {
            return false;
        }

        if ((int) ($depositInvoice['paid_amount'] ?? 0) !== 0) {
            return false;
        }

        $this->repository->update((int) $depositInvoice['id'], [
            'total_amount' => $newDepositAmount,
            'updated_at'   => wp_date('Y-m-d H:i:s'),
        ]);

        $this->audit->log('synced', 'invoice', (int) $depositInvoice['id'], $depositInvoice, [
            'reason'     => 'contract_deposit_changed',
            'new_amount' => $newDepositAmount,
        ]);

        return true;
    }

    /**
     * Sync pending rent invoices when the contract's rent_amount changes.
     *
     * Only updates invoices that have NOT received any payment or deposit deduction
     * (paid_amount == 0 AND deposit_applied_amount == 0).
     *
     * @return int Count of updated invoices.
     */
    public function syncPendingRentInvoices(int $contractId, int $newRentAmount): int
    {
        $invoices = $this->repository->findByContractId($contractId);
        $count = 0;

        foreach ($invoices as $invoice) {
            if ((string) ($invoice['type'] ?? '') !== 'rent') {
                continue;
            }

            if ((string) ($invoice['status'] ?? '') !== 'pending') {
                continue;
            }

            if ((int) ($invoice['paid_amount'] ?? 0) !== 0) {
                continue;
            }

            if ((int) ($invoice['deposit_applied_amount'] ?? 0) !== 0) {
                continue;
            }

            $this->repository->update((int) $invoice['id'], [
                'total_amount' => $newRentAmount,
                'updated_at'   => wp_date('Y-m-d H:i:s'),
            ]);

            $this->audit->log('synced', 'invoice', (int) $invoice['id'], $invoice, [
                'reason'     => 'contract_rent_changed',
                'new_amount' => $newRentAmount,
            ]);

            $count++;
        }

        return $count;
    }

    /**
     * Update an existing invoice.
     *
     * Only total_amount, due_date, period_start, and period_end can be updated.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $before = $this->repository->findOrFail($id);

        $validated = $this->validateUpdate($data);

        $updateData = [];

        if (isset($validated['total_amount'])) {
            $updateData['total_amount'] = (int) $validated['total_amount'];
        }
        if (isset($validated['due_date'])) {
            $updateData['due_date'] = $validated['due_date'];
        }
        if (isset($validated['period_start'])) {
            $updateData['period_start'] = $validated['period_start'];
        }
        if (isset($validated['period_end'])) {
            $updateData['period_end'] = $validated['period_end'];
        }

        $updateData['updated_at'] = wp_date('Y-m-d H:i:s');

        $this->repository->update($id, $updateData);

        $this->audit->log('updated', 'invoice', $id, $before, $updateData);
    }

    /**
     * Batch operation: find all overdue invoices and update status to 'overdue'.
     *
     * @return int Count of updated invoices.
     */
    public function markOverdue(): int
    {
        $overdue = $this->repository->findOverdue();
        $count = 0;

        foreach ($overdue as $invoice) {
            $this->repository->update((int) $invoice['id'], [
                'status'     => 'overdue',
                'updated_at' => wp_date('Y-m-d H:i:s'),
            ]);
            $count++;
        }

        return $count;
    }

    /**
     * Void all pending/partial/overdue invoices for a contract.
     *
     * Used when terminating or cancelling a contract.
     * Does NOT open its own transaction — must be called within caller's transaction.
     *
     * @return array{count: int, deposit_applied_recovered: int} Void result details.
     */
    public function voidPendingByContract(int $contractId): array
    {
        $invoices = $this->repository->findByContractId($contractId);
        $count = 0;
        $depositAppliedRecovered = 0;

        foreach ($invoices as $invoice) {
            $status = (string) ($invoice['status'] ?? '');

            if (!in_array($status, ['pending', 'partial', 'overdue'], true)) {
                continue;
            }

            // Track deposit_applied_amount that was on voided invoices.
            $depositAppliedRecovered += (int) ($invoice['deposit_applied_amount'] ?? 0);

            $this->repository->updateStatus((int) $invoice['id'], 'voided');
            $this->audit->log('voided', 'invoice', (int) $invoice['id'], $invoice, [
                'reason' => 'contract_terminated',
            ]);
            $count++;
        }

        return [
            'count' => $count,
            'deposit_applied_recovered' => $depositAppliedRecovered,
        ];
    }

    /**
     * Delete an invoice.
     *
     * Only invoices with no payments received (paid_amount == 0) can be deleted.
     */
    public function delete(int $id): void
    {
        $invoice = $this->repository->findOrFail($id);

        if ((int) ($invoice['paid_amount'] ?? 0) !== 0) {
            throw new \LogicException('Cannot delete an invoice that has received payments.');
        }

        $this->repository->delete($id);

        $this->audit->log('deleted', 'invoice', $id, $invoice);
    }

    /**
     * Validate data for creating an invoice.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validateCreate(array $data): array
    {
        $validator = new Validator([
            'contract_id'  => [new RequiredRule(), new NumericRule(min: 1)],
            'type'         => [],
            'period_start' => [new RequiredRule()],
            'period_end'   => [new RequiredRule()],
            'total_amount' => [new RequiredRule(), new NumericRule(min: 1)],
            'due_date'     => [new RequiredRule()],
        ]);

        return $validator->validate($data);
    }

    /**
     * Validate data for updating an invoice.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validateUpdate(array $data): array
    {
        $validator = new Validator([
            'total_amount' => [new RequiredRule(), new NumericRule(min: 1)],
            'due_date'     => [new RequiredRule()],
            'period_start' => [new RequiredRule()],
            'period_end'   => [new RequiredRule()],
        ]);

        return $validator->validate($data);
    }
}
