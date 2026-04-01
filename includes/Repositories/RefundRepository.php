<?php

declare(strict_types=1);

namespace Cosiana\Repositories;

use Cosiana\Core\Database\AbstractRepository;

class RefundRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'refunds';
    }

    /**
     * Find all refunds for a contract, ordered newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByContractId(int $contractId): array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE contract_id = %d ORDER BY created_at DESC",
            $contractId,
        );

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Find all refunds for a specific payment.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByPaymentId(int $paymentId): array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE payment_id = %d ORDER BY created_at DESC",
            $paymentId,
        );

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Get the total amount already refunded for a specific payment.
     *
     * Only counts completed + processing refunds (not failed ones).
     */
    public function getRefundedAmountByPayment(int $paymentId): int
    {
        $query = $this->wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$this->table}
             WHERE payment_id = %d AND status IN ('completed', 'processing')",
            $paymentId,
        );

        return (int) $this->wpdb->get_var($query);
    }
}
