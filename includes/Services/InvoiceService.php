<?php

declare(strict_types=1);

namespace Cosiana\Services;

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

        // Generate invoice number
        $yearMonth = date('Ym');
        $seq = $this->repository->getNextSequence($yearMonth);
        $invoiceNo = sprintf('INV-%s-%04d', $yearMonth, $seq);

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
     * Void all pending/partial invoices for a contract.
     *
     * Used when terminating or cancelling a contract.
     * Does NOT open its own transaction — must be called within caller's transaction.
     *
     * @return int Count of voided invoices.
     */
    public function voidPendingByContract(int $contractId): int
    {
        $invoices = $this->repository->findByContractId($contractId);
        $count = 0;

        foreach ($invoices as $invoice) {
            $status = (string) ($invoice['status'] ?? '');

            if (!in_array($status, ['pending', 'partial'], true)) {
                continue;
            }

            $this->repository->updateStatus((int) $invoice['id'], 'voided');
            $this->audit->log('voided', 'invoice', (int) $invoice['id'], $invoice, [
                'reason' => 'contract_terminated',
            ]);
            $count++;
        }

        return $count;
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
