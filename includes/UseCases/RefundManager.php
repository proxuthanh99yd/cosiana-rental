<?php

declare(strict_types=1);

namespace Cosiana\UseCases;

use Cosiana\Core\Database\TransactionManager;
use Cosiana\Core\Exceptions\BusinessException;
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
    ) {
        parent::__construct($tx, $audit);
    }

    /**
     * Process a manual refund from contract's refundable credit.
     *
     * @param array{contract_id: int, amount: int, method: string} $data
     * @return array{refunded: int, remaining: int}
     */
    public function handle(array $data): array
    {
        return $this->transactional(function () use ($data): array {
            $contractId = (int) $data['contract_id'];
            $amount = (int) $data['amount'];
            $method = (string) $data['method'];

            $contract = $this->contractService->findOrFail($contractId);
            $available = (int) ($contract['refundable_amount'] ?? 0);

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

            $this->contractService->decreaseRefundable($contractId, $amount);

            $this->ledgerService->appendEntry(
                'contract',
                $contractId,
                'debit',
                $amount,
                sprintf('Refund to tenant via %s', $method),
            );

            $this->auditWrite('refund', 'contract', $contractId, [
                'refundable_before' => $available,
            ], [
                'refunded'          => $amount,
                'method'            => $method,
                'refundable_after'  => $available - $amount,
            ]);

            return [
                'refunded'  => $amount,
                'remaining' => $available - $amount,
            ];
        });
    }
}
