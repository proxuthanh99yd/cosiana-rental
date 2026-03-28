<?php

declare(strict_types=1);

namespace Cosiana\UseCases;

use Cosiana\Core\Events\EventDispatcherInterface;
use Cosiana\Domain\Policies\ContractPolicy;
use Cosiana\Domain\Policies\PaymentPolicy;
use Cosiana\Events\ContractActivated;
use Cosiana\Events\PaymentVerified;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Services\BookingService;
use Cosiana\Services\ContractService;
use Cosiana\Services\PaymentService;

class PaymentVerifierManager extends UseCase
{
    public function __construct(
        \Cosiana\Core\Database\TransactionManager $tx,
        \Cosiana\Services\AuditLogService $audit,
        private readonly PaymentService $service,
        private readonly PaymentPolicy $policy,
        private readonly EventDispatcherInterface $events,
        private readonly InvoiceRepository $invoiceRepo,
        private readonly ContractService $contractService,
        private readonly BookingService $bookingService,
        private readonly ContractPolicy $contractPolicy,
    ) {
        parent::__construct($tx, $audit);
    }

    /**
     * Create a new payment record.
     *
     * @param array<string, mixed> $data
     * @return int The new (or existing) payment ID.
     */
    public function create(array $data): int
    {
        return $this->transactional(function () use ($data): int {
            $id = $this->service->create($data);

            $this->auditWrite('created', 'payment', $id, null, $data);

            return $id;
        });
    }

    /**
     * Verify a pending payment (with its own transaction boundary).
     *
     * Use this when calling verify as a standalone operation.
     * For composing inside another transaction, use verifyInternal().
     */
    public function verify(int $id): void
    {
        $this->transactional(function () use ($id): void {
            $this->verifyInternal($id);
        });
    }

    /**
     * Verify a pending payment (no transaction wrapper).
     *
     * Must be called inside an existing transaction.
     *
     * Flow:
     * 1. Lock payment row (via PaymentService::verify → findForVerification)
     * 2. Lock invoice row (SELECT ... FOR UPDATE)
     * 3. Idempotency check (PaymentService checks status === pending)
     * 4. Verify payment + update invoice paid_amount + ledger
     * 5. IF deposit invoice AND fully paid:
     *    a. Activate contract (booking → active)
     *    b. Generate rent invoices
     *    c. Apply deposit deduction across rent invoices (reverse order)
     *    d. Track excess as refundable_amount
     *    e. Dispatch ContractActivated event
     * 6. ELSE: Dispatch PaymentVerified event
     */
    public function verifyInternal(int $id): void
    {
        // Step 1-4: PaymentService handles locking, idempotency check,
        // status update, invoice paid_amount recalculation, and ledger entry.
        $payment = $this->service->findOrFail($id);

        // Lock the invoice row before verify to prevent concurrent modifications
        $invoice = $this->invoiceRepo->findForUpdate((int) $payment['invoice_id']);
        if ($invoice === null) {
            throw new \Cosiana\Core\Exceptions\EntityNotFoundException('invoice', (int) $payment['invoice_id']);
        }

        $this->service->verify($id);

        // Re-read invoice after verify (paid_amount has been updated)
        $invoice = $this->invoiceRepo->findOrFail((int) $payment['invoice_id']);

        $invoiceType = (string) ($invoice['type'] ?? 'rent');
        $totalAmount = (int) $invoice['total_amount'];
        $paidAmount = (int) $invoice['paid_amount'];
        $depositApplied = (int) ($invoice['deposit_applied_amount'] ?? 0);

        // Capture overpayment as refundable credit (non-deposit invoices only;
        // deposit excess is handled separately in handleDepositFullyPaid).
        $overpayment = ($paidAmount + $depositApplied) - $totalAmount;
        if ($overpayment > 0 && $invoiceType !== 'deposit') {
            $contractId = (int) $invoice['contract_id'];
            $this->contractService->increaseRefundable($contractId, $overpayment);
            $this->auditWrite('overpayment_to_credit', 'contract', $contractId, null, [
                'invoice_id'  => (int) $invoice['id'],
                'overpayment' => $overpayment,
            ]);
        }

        $isFullyPaid = ($paidAmount + $depositApplied) >= $totalAmount;

        // Step 5: Deposit-specific activation flow
        if ($invoiceType === 'deposit' && $isFullyPaid) {
            $this->handleDepositFullyPaid($invoice);
            return;
        }

        // Step 6: Regular payment event
        $this->events->dispatchAfterCommit(
            new PaymentVerified(
                $id,
                (int) $payment['invoice_id'],
                (int) $payment['amount'],
                get_current_user_id() ?: 0,
            ),
        );
    }

    /**
     * Handle deposit invoice fully paid: activate contract + generate invoices + apply deduction.
     *
     * @param array<string, mixed> $depositInvoice
     */
    private function handleDepositFullyPaid(array $depositInvoice): void
    {
        $contractId = (int) $depositInvoice['contract_id'];
        $contract = $this->contractService->findOrFail($contractId);

        // Only activate if contract is still in booking status
        if ((string) $contract['status'] !== 'booking') {
            return;
        }

        // 5a. Activate contract (booking → active)
        $this->contractPolicy->assertCanActivate($contract);
        $this->contractService->activate($contractId);

        // 5b. Generate rent invoices
        $paymentMonths = (int) ($contract['payment_months'] ?? 1);
        $rentInvoices = $this->bookingService->generateRentInvoices(
            $contractId,
            (string) $contract['start_date'],
            (string) $contract['end_date'],
            (int) $contract['rent_amount'],
            $paymentMonths,
        );

        // 5c. Apply deposit deduction across rent invoices (last to first)
        // Source of truth: deposit amount = what was actually paid on the deposit invoice
        $depositAmount = (int) $depositInvoice['paid_amount'];
        $remainingDeposit = $depositAmount;

        foreach (array_reverse($rentInvoices) as $rentInvoice) {
            if ($remainingDeposit <= 0) {
                break;
            }

            $invoiceTotal = (int) $rentInvoice['total_amount'];
            $apply = min($remainingDeposit, $invoiceTotal);

            // Atomic update: deposit_applied_amount += $apply
            $this->invoiceRepo->increaseDepositApplied((int) $rentInvoice['id'], $apply);

            // If deposit covers the full invoice, mark status as paid
            // but do NOT touch paid_amount — that tracks real payment receipts only
            if ($apply >= $invoiceTotal) {
                $this->invoiceRepo->updateStatus((int) $rentInvoice['id'], 'paid');
            }

            $remainingDeposit -= $apply;
        }

        // 5d. Track excess as refundable
        if ($remainingDeposit > 0) {
            $this->contractService->increaseRefundable($contractId, $remainingDeposit);
        }

        // 5d-bis. Auto-apply refundable credit to rent invoices (forward order).
        // Re-read contract to get the current refundable_amount after deposit excess tracking.
        $contract = $this->contractService->findOrFail($contractId);
        $remainingCredit = (int) ($contract['refundable_amount'] ?? 0);

        if ($remainingCredit > 0) {
            $totalCreditApplied = 0;

            foreach ($rentInvoices as $rentInvoice) {
                if ($remainingCredit <= 0) {
                    break;
                }

                // Re-read to get deposit_applied_amount set in step 5c
                $inv = $this->invoiceRepo->findOrFail((int) $rentInvoice['id']);
                $gap = (int) $inv['total_amount'] - (int) ($inv['deposit_applied_amount'] ?? 0);

                if ($gap <= 0) {
                    continue;
                }

                $apply = min($remainingCredit, $gap);
                $this->invoiceRepo->increaseDepositApplied((int) $inv['id'], $apply);

                if ($apply >= $gap) {
                    $this->invoiceRepo->updateStatus((int) $inv['id'], 'paid');
                }

                $remainingCredit -= $apply;
                $totalCreditApplied += $apply;
            }

            if ($totalCreditApplied > 0) {
                $this->contractService->decreaseRefundable($contractId, $totalCreditApplied);
            }
        }

        // 5e. Dispatch ContractActivated event (AFTER COMMIT)
        $rentInvoiceIds = array_map(fn(array $inv) => (int) $inv['id'], $rentInvoices);

        $this->events->dispatchAfterCommit(
            new ContractActivated(
                $contractId,
                (string) $contract['contract_no'],
                $depositAmount,
                (int) $depositInvoice['id'],
                $rentInvoiceIds,
            ),
        );
    }

    /**
     * Reject a pending payment.
     */
    public function reject(int $id): void
    {
        $payment = $this->service->findOrFail($id);

        $this->policy->assertCanReject($payment);

        $this->service->reject($id);
    }

    /**
     * Update editable fields on a pending payment.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $payment = $this->service->findOrFail($id);

        $this->policy->assertCanEdit($payment);

        $this->service->update($id, $data);
    }

    /**
     * Delete a pending payment.
     */
    public function delete(int $id): void
    {
        $payment = $this->service->findOrFail($id);

        $this->policy->assertCanDelete($payment);

        $this->service->delete($id);
    }
}
