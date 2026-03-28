<?php

declare(strict_types=1);

namespace Cosiana\Services;

use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Core\Validation\Rules\InArrayRule;
use Cosiana\Core\Validation\Rules\NumericRule;
use Cosiana\Core\Validation\Rules\RequiredRule;
use Cosiana\Core\Validation\Validator;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Repositories\PaymentRepository;

class PaymentService
{
    public function __construct(
        private readonly PaymentRepository $repository,
        private readonly InvoiceRepository $invoiceRepo,
        private readonly LedgerService $ledgerService,
        private readonly AuditLogService $audit,
    ) {
    }

    /**
     * Find a payment by ID or throw EntityNotFoundException.
     *
     * @return array<string, mixed>
     */
    public function findOrFail(int $id): array
    {
        return $this->repository->findOrFail($id);
    }

    /**
     * Create a new payment record.
     *
     * Implements idempotency: if an idempotency_key is supplied and a matching
     * payment already exists the existing ID is returned without a new insert.
     *
     * @param array<string, mixed> $data
     * @return int The new (or existing) payment ID.
     */
    public function create(array $data): int
    {
        $validator = new Validator([
            'invoice_id'      => [new RequiredRule(), new NumericRule(min: 1)],
            'amount'          => [new RequiredRule(), new NumericRule(min: 1)],
            'method'          => [new RequiredRule(), new InArrayRule(['cash', 'bank_transfer'])],
            'transaction_ref' => [],
            'idempotency_key' => [],
        ]);

        $validated = $validator->validate($data);

        // Idempotency check — return early if this key was already processed.
        if (!empty($validated['idempotency_key'])) {
            $existing = $this->repository->findByIdempotencyKey((string) $validated['idempotency_key']);
            if ($existing !== null) {
                return (int) $existing['id'];
            }
        }

        // Ensure the referenced invoice exists.
        $this->invoiceRepo->findOrFail((int) $validated['invoice_id']);

        $insertData = [
            'invoice_id'      => (int) $validated['invoice_id'],
            'amount'          => (int) $validated['amount'],
            'method'          => (string) $validated['method'],
            'transaction_ref' => isset($validated['transaction_ref']) && $validated['transaction_ref'] !== ''
                ? (string) $validated['transaction_ref']
                : null,
            'idempotency_key' => isset($validated['idempotency_key']) && $validated['idempotency_key'] !== ''
                ? (string) $validated['idempotency_key']
                : null,
            'status'     => 'pending',
            'paid_at'    => isset($data['paid_at']) && $data['paid_at'] !== ''
                ? (string) $data['paid_at']
                : null,
            'created_at' => wp_date('Y-m-d H:i:s'),
        ];

        $id = $this->repository->insert($insertData);

        $this->audit->log('created', 'payment', $id, null, $insertData);

        return $id;
    }

    /**
     * Verify a pending payment.
     *
     * Uses SELECT … FOR UPDATE to prevent concurrent double-verification
     * of the same payment and to ensure the invoice paid_amount is updated
     * atomically. Transaction boundary is managed by the UseCase layer.
     *
     * @throws BusinessException If the payment is not in pending status.
     */
    public function verify(int $id): void
    {
        // Acquire a row-level lock on the payment row.
        $payment = $this->repository->findForVerification($id);

        if ($payment === null) {
            throw new \Cosiana\Core\Exceptions\EntityNotFoundException('payment', $id);
        }

        if ((string) $payment['status'] !== 'pending') {
            throw new BusinessException(
                sprintf('Payment #%d cannot be verified: current status is "%s".', $id, $payment['status']),
                'PAYMENT_NOT_PENDING',
            );
        }

        // Pre-verify overpayment guard: check BEFORE stamping verified.
        $invoiceId = (int) $payment['invoice_id'];
        $invoice = $this->invoiceRepo->findOrFail($invoiceId);
        $totalAmount = (int) $invoice['total_amount'];
        $depositApplied = (int) ($invoice['deposit_applied_amount'] ?? 0);
        $currentPaid = (int) ($this->repository->sumVerifiedByInvoiceId($invoiceId));
        $projectedPaid = $currentPaid + (int) $payment['amount'];

        if (($projectedPaid + $depositApplied) > $totalAmount) {
            throw new BusinessException(
                sprintf(
                    'Payment would cause overpayment: paid %s + deposit %s > invoice total %s.',
                    number_format($projectedPaid),
                    number_format($depositApplied),
                    number_format($totalAmount),
                ),
                'OVERPAYMENT',
            );
        }

        // Stamp the payment as verified.
        $this->repository->update($id, [
            'status'      => 'verified',
            'verified_at' => wp_date('Y-m-d H:i:s'),
            'verified_by' => get_current_user_id() ?: null,
        ]);

        // Recalculate invoice paid amount (includes this newly verified payment).
        $newPaidAmount = $this->repository->sumVerifiedByInvoiceId($invoiceId);

        $newInvoiceStatus = ($newPaidAmount + $depositApplied) >= $totalAmount ? 'paid' : 'partial';

        $this->invoiceRepo->updatePaidAmount($invoiceId, $newPaidAmount, $newInvoiceStatus);

        // Append ledger credit entry.
        $this->ledgerService->appendEntry(
            'invoice',
            $invoiceId,
            'credit',
            (int) $payment['amount'],
            'Payment verified #' . $id,
        );

        $this->audit->log('verified', 'payment', $id, $payment);
    }

    /**
     * Reject a pending payment.
     *
     * @throws BusinessException If the payment is not in pending status.
     */
    public function reject(int $id): void
    {
        $payment = $this->repository->findOrFail($id);

        if ((string) $payment['status'] !== 'pending') {
            throw new BusinessException(
                sprintf('Payment #%d cannot be rejected: current status is "%s".', $id, $payment['status']),
                'PAYMENT_NOT_PENDING',
            );
        }

        $this->repository->update($id, [
            'status'      => 'rejected',
            'verified_at' => wp_date('Y-m-d H:i:s'),
            'verified_by' => get_current_user_id() ?: null,
        ]);

        $this->audit->log('rejected', 'payment', $id, $payment);
    }

    /**
     * Update editable fields on a pending payment.
     *
     * Only pending payments may be edited.
     *
     * @param array<string, mixed> $data
     * @throws \LogicException If the payment is not pending.
     */
    public function update(int $id, array $data): void
    {
        $payment = $this->repository->findOrFail($id);

        if ((string) $payment['status'] !== 'pending') {
            throw new \LogicException(
                sprintf('Payment #%d cannot be edited: only pending payments may be updated.', $id),
            );
        }

        $validator = new Validator([
            'invoice_id'      => [new RequiredRule(), new NumericRule(min: 1)],
            'amount'          => [new RequiredRule(), new NumericRule(min: 1)],
            'method'          => [new RequiredRule(), new InArrayRule(['cash', 'bank_transfer'])],
            'transaction_ref' => [],
            'idempotency_key' => [],
        ]);

        $validated = $validator->validate($data);

        // Ensure the referenced invoice exists.
        $this->invoiceRepo->findOrFail((int) $validated['invoice_id']);

        $updateData = [
            'invoice_id'      => (int) $validated['invoice_id'],
            'amount'          => (int) $validated['amount'],
            'method'          => (string) $validated['method'],
            'transaction_ref' => isset($validated['transaction_ref']) && $validated['transaction_ref'] !== ''
                ? (string) $validated['transaction_ref']
                : null,
            'idempotency_key' => isset($validated['idempotency_key']) && $validated['idempotency_key'] !== ''
                ? (string) $validated['idempotency_key']
                : null,
            'paid_at' => isset($data['paid_at']) && $data['paid_at'] !== ''
                ? (string) $data['paid_at']
                : null,
        ];

        $this->repository->update($id, $updateData);

        $this->audit->log('updated', 'payment', $id, $payment, $updateData);
    }

    /**
     * Delete a payment.
     *
     * Only pending payments may be deleted; verified and rejected payments are
     * permanent records.
     *
     * @throws \LogicException If the payment is not pending.
     */
    public function delete(int $id): void
    {
        $payment = $this->repository->findOrFail($id);

        if ((string) $payment['status'] !== 'pending') {
            throw new \LogicException(
                sprintf('Payment #%d cannot be deleted: only pending payments may be deleted.', $id),
            );
        }

        $this->repository->delete($id);

        $this->audit->log('deleted', 'payment', $id, $payment);
    }
}
