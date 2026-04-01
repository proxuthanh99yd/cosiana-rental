<?php

declare(strict_types=1);

namespace Cosiana\Repositories;

use Cosiana\Core\Database\AbstractRepository;

class VnpayTransactionRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'vnpay_transactions';
    }

    /**
     * Find a transaction by its unique VNPay txn_ref.
     *
     * @return array<string, mixed>|null
     */
    public function findByTxnRef(string $txnRef): ?array
    {
        return $this->findOneBy('txn_ref', $txnRef);
    }

    /**
     * Find the latest pending transaction for an invoice.
     *
     * @return array<string, mixed>|null
     */
    public function findPendingByInvoiceId(int $invoiceId): ?array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table}
             WHERE invoice_id = %d AND status = 'pending' AND expired_at > NOW()
             ORDER BY created_at DESC
             LIMIT 1",
            $invoiceId,
        );

        $row = $this->wpdb->get_row($query, ARRAY_A);

        return is_array($row) ? $row : null;
    }

    /**
     * Mark a transaction as successfully paid.
     */
    public function markSuccess(
        int $id,
        string $vnpTransactionNo,
        string $bankCode,
        int $paymentId,
    ): void {
        $this->update($id, [
            'status'             => 'success',
            'vnp_transaction_no' => $vnpTransactionNo,
            'vnp_bank_code'      => $bankCode,
            'vnp_response_code'  => '00',
            'payment_id'         => $paymentId,
            'paid_at'            => wp_date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Mark a transaction as failed with a VNPay response code.
     */
    public function markFailed(int $id, string $responseCode): void
    {
        $this->update($id, [
            'status'            => 'failed',
            'vnp_response_code' => $responseCode,
        ]);
    }

    /**
     * Expire all pending transactions past their expiry time.
     *
     * @return int Number of rows updated.
     */
    public function expirePending(): int
    {
        $this->wpdb->query(
            "UPDATE {$this->table}
             SET status = 'expired'
             WHERE status = 'pending' AND expired_at < NOW()",
        );

        return (int) $this->wpdb->rows_affected;
    }
}
