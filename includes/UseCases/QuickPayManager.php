<?php

declare(strict_types=1);

namespace Cosiana\UseCases;

use Cosiana\Core\Database\TransactionManager;
use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Services\AuditLogService;
use Cosiana\Services\PaymentService;

class QuickPayManager extends UseCase
{
    public function __construct(
        TransactionManager $tx,
        AuditLogService $audit,
        private readonly PaymentService $paymentService,
        private readonly PaymentVerifierManager $paymentVerifier,
        private readonly InvoiceRepository $invoiceRepo,
    ) {
        parent::__construct($tx, $audit);
    }

    /**
     * Create a payment and verify it in a single atomic transaction.
     *
     * Flow:
     * 1. Lock invoice row (FOR UPDATE)
     * 2. Validate invoice is payable (pending/partial)
     * 3. Validate amount <= remaining balance
     * 4. Create payment
     * 5. Verify payment (via verifyInternal — no nested tx)
     *
     * @param array{invoice_id: int, amount: int, method: string} $data
     * @return array{payment_id: int, invoice_status: string}
     */
    public function handle(array $data): array
    {
        return $this->transactional(function () use ($data): array {
            $invoiceId = (int) $data['invoice_id'];
            $amount = (int) $data['amount'];
            $method = (string) $data['method'];

            // 1. Lock invoice
            $invoice = $this->invoiceRepo->findForUpdate($invoiceId);
            if ($invoice === null) {
                throw new \Cosiana\Core\Exceptions\EntityNotFoundException('invoice', $invoiceId);
            }

            // 2. Validate invoice is payable
            $status = (string) ($invoice['status'] ?? '');
            if (!in_array($status, ['pending', 'partial'], true)) {
                throw new BusinessException(
                    'Invoice is already paid or cannot receive payments.',
                    'INVOICE_NOT_PAYABLE',
                );
            }

            // 3. Validate amount against remaining balance
            $totalAmount = (int) $invoice['total_amount'];
            $paidAmount = (int) ($invoice['paid_amount'] ?? 0);
            $depositApplied = (int) ($invoice['deposit_applied_amount'] ?? 0);
            $remaining = $totalAmount - $paidAmount - $depositApplied;

            if ($amount <= 0) {
                throw new BusinessException(
                    'Payment amount must be greater than zero.',
                    'INVALID_AMOUNT',
                );
            }

            if ($amount > $remaining) {
                throw new BusinessException(
                    sprintf(
                        'Amount %s exceeds remaining balance %s.',
                        number_format($amount),
                        number_format($remaining),
                    ),
                    'AMOUNT_EXCEEDS_REMAINING',
                );
            }

            // 4. Create payment
            $paymentId = $this->paymentService->create([
                'invoice_id' => $invoiceId,
                'amount'     => $amount,
                'method'     => $method,
            ]);

            // 5. Verify immediately (no nested tx — uses verifyInternal)
            $this->paymentVerifier->verifyInternal($paymentId);

            $this->auditWrite('quick_pay', 'payment', $paymentId, null, [
                'invoice_id' => $invoiceId,
                'amount'     => $amount,
                'method'     => $method,
            ]);

            // Re-read invoice for updated status
            $updatedInvoice = $this->invoiceRepo->findOrFail($invoiceId);

            return [
                'payment_id'     => $paymentId,
                'invoice_status' => (string) ($updatedInvoice['status'] ?? ''),
            ];
        });
    }
}
