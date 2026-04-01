<?php

declare(strict_types=1);

namespace Cosiana\UseCases;

use Cosiana\Core\Database\TransactionManager;
use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Gateway\VnpayGateway;
use Cosiana\Repositories\RefundRepository;
use Cosiana\Services\AuditLogService;
use Cosiana\Services\ContractService;
use Cosiana\Services\LedgerService;

class RefundManager extends UseCase
{
    public function __construct(
        TransactionManager $tx,
        AuditLogService $audit,
        private readonly ContractService $contractService,
        private readonly LedgerService $ledgerService,
        private readonly RefundRepository $refundRepo,
        private readonly VnpayGateway $vnpayGateway,
    ) {
        parent::__construct($tx, $audit);
    }

    /**
     * Process a refund from contract's refundable credit.
     *
     * Supports:
     * - Manual refund (cash/bank_transfer): deducts credit + creates refund record immediately
     * - VNPay refund: calls VNPay Refund API, then deducts credit on success/processing
     *
     * @param array{
     *     contract_id: int,
     *     amount: int,
     *     method: string,
     *     payment_id?: int,
     *     reason?: string,
     * } $data
     * @return array{refund_id: int, refunded: int, remaining: int, vnpay_status?: string}
     */
    public function handle(array $data): array
    {
        $contractId = (int) $data['contract_id'];
        $amount     = (int) $data['amount'];
        $method     = (string) $data['method'];
        $paymentId  = isset($data['payment_id']) ? (int) $data['payment_id'] : null;
        $reason     = isset($data['reason']) ? (string) $data['reason'] : null;

        // VNPay refund: call API first (outside transaction since it's an external call)
        if ($method === 'vnpay') {
            return $this->handleVnpayRefund($contractId, $amount, $paymentId, $reason);
        }

        // Manual refund: cash / bank_transfer
        return $this->handleManualRefund($contractId, $amount, $method, $paymentId, $reason);
    }

    /**
     * Handle a manual (cash/bank_transfer) refund.
     *
     * @return array{refund_id: int, refunded: int, remaining: int}
     */
    private function handleManualRefund(
        int $contractId,
        int $amount,
        string $method,
        ?int $paymentId,
        ?string $reason,
    ): array {
        return $this->transactional(function () use ($contractId, $amount, $method, $paymentId, $reason): array {
            $contract  = $this->contractService->findOrFail($contractId);
            $available = (int) ($contract['refundable_amount'] ?? 0);

            $this->validateAmount($amount, $available);

            $this->contractService->decreaseRefundable($contractId, $amount);

            $this->ledgerService->appendEntry(
                'contract',
                $contractId,
                'debit',
                $amount,
                sprintf('Refund to tenant via %s', $method),
            );

            $refundId = $this->refundRepo->insert([
                'contract_id'  => $contractId,
                'payment_id'   => $paymentId,
                'amount'       => $amount,
                'method'       => $method,
                'status'       => 'completed',
                'reason'       => $reason,
                'processed_by' => get_current_user_id() ?: null,
                'processed_at' => wp_date('Y-m-d H:i:s'),
                'created_at'   => wp_date('Y-m-d H:i:s'),
            ]);

            $this->auditWrite('refund', 'contract', $contractId, [
                'refundable_before' => $available,
            ], [
                'refund_id'         => $refundId,
                'refunded'          => $amount,
                'method'            => $method,
                'payment_id'        => $paymentId,
                'refundable_after'  => $available - $amount,
            ]);

            return [
                'refund_id' => $refundId,
                'refunded'  => $amount,
                'remaining' => $available - $amount,
            ];
        });
    }

    /**
     * Handle a VNPay API refund.
     *
     * The VNPay API call happens outside the DB transaction (external HTTP),
     * but the credit deduction is wrapped in a transaction.
     *
     * @return array{refund_id: int, refunded: int, remaining: int, vnpay_status: string}
     */
    private function handleVnpayRefund(
        int $contractId,
        int $amount,
        ?int $paymentId,
        ?string $reason,
    ): array {
        if ($paymentId === null || $paymentId <= 0) {
            throw new BusinessException(
                'A specific payment must be selected for VNPay refunds.',
                'PAYMENT_REQUIRED',
            );
        }

        // Pre-validate credit before calling VNPay API
        $contract  = $this->contractService->findOrFail($contractId);
        $available = (int) ($contract['refundable_amount'] ?? 0);
        $this->validateAmount($amount, $available);

        $currentUser = wp_get_current_user();
        $createdBy   = $currentUser->user_login ?: 'admin';
        $ipAddress   = $_SERVER['SERVER_ADDR'] ?? '127.0.0.1';

        // Call VNPay Refund API (external, may throw BusinessException)
        $vnpayResult = $this->vnpayGateway->refund($paymentId, $amount, $createdBy, $ipAddress);

        // VNPay call succeeded — now deduct credit in a transaction
        $this->transactional(function () use ($contractId, $amount, $available, $vnpayResult, $reason): void {
            $this->contractService->decreaseRefundable($contractId, $amount);

            $this->ledgerService->appendEntry(
                'contract',
                $contractId,
                'debit',
                $amount,
                sprintf('Refund to tenant via VNPay (refund #%d)', $vnpayResult['refund_id']),
            );

            // Update the refund record with reason
            if ($reason !== null && $reason !== '') {
                $this->refundRepo->update($vnpayResult['refund_id'], [
                    'reason' => $reason,
                ]);
            }

            $this->auditWrite('refund', 'contract', $contractId, [
                'refundable_before' => $available,
            ], [
                'refund_id'         => $vnpayResult['refund_id'],
                'refunded'          => $amount,
                'method'            => 'vnpay',
                'vnpay_status'      => $vnpayResult['status'],
                'refundable_after'  => $available - $amount,
            ]);
        });

        return [
            'refund_id'    => $vnpayResult['refund_id'],
            'refunded'     => $amount,
            'remaining'    => $available - $amount,
            'vnpay_status' => $vnpayResult['status'],
        ];
    }

    /**
     * Validate the refund amount.
     *
     * @throws BusinessException
     */
    private function validateAmount(int $amount, int $available): void
    {
        if ($amount <= 0) {
            throw new BusinessException(
                'Refund amount must be greater than zero.',
                'INVALID_AMOUNT',
            );
        }

        if ($amount > $available) {
            throw new BusinessException(
                sprintf(
                    'Refund amount %s exceeds available credit %s.',
                    number_format($amount),
                    number_format($available),
                ),
                'INSUFFICIENT_CREDIT',
            );
        }
    }
}
