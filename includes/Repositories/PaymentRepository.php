<?php

declare(strict_types=1);

namespace Cosiana\Repositories;

use Cosiana\Core\Database\AbstractRepository;
use Cosiana\Core\Database\SoftDeletes;

class PaymentRepository extends AbstractRepository
{
    use SoftDeletes;
    protected function tableName(): string
    {
        return 'payments';
    }

    /**
     * Find all payments belonging to an invoice.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByInvoiceId(int $invoiceId): array
    {
        return $this->findBy('invoice_id', $invoiceId);
    }

    /**
     * Find a payment by its idempotency key.
     *
     * @return array<string, mixed>|null
     */
    public function findByIdempotencyKey(string $key): ?array
    {
        return $this->findOneBy('idempotency_key', $key);
    }

    /**
     * Find a payment by ID with a FOR UPDATE lock for transactional verification.
     *
     * Must be called inside an open transaction.
     *
     * @return array<string, mixed>|null
     */
    public function findForVerification(int $id): ?array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE id = %d AND deleted_at IS NULL FOR UPDATE",
            $id,
        );

        $row = $this->wpdb->get_row($query, ARRAY_A);

        return is_array($row) ? $row : null;
    }

    /**
     * Sum all verified payment amounts for a given invoice.
     */
    public function sumVerifiedByInvoiceId(int $invoiceId): int
    {
        $query = $this->wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$this->table} WHERE invoice_id = %d AND status = 'verified' AND deleted_at IS NULL",
            $invoiceId,
        );

        return (int) $this->wpdb->get_var($query);
    }

    /**
     * Sum verified payment amounts for a given month.
     *
     * @param string $yearMonth Format: Y-m (e.g. "2026-03")
     */
    public function sumVerifiedByMonth(string $yearMonth): int
    {
        $query = $this->wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$this->table}
             WHERE status = 'verified'
               AND DATE_FORMAT(paid_at, '%%Y-%%m') = %s
               AND deleted_at IS NULL",
            $yearMonth,
        );

        return (int) $this->wpdb->get_var($query);
    }

    /**
     * Paginate payments with JOIN to invoices for invoice_no display.
     *
     * @param array{
     *     where?: array<string, mixed>,
     *     orderby?: string,
     *     order?: string,
     *     search?: string,
     *     search_columns?: string[],
     * } $args
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function paginate(int $perPage, int $currentPage, array $args = []): array
    {
        $offset = ($currentPage - 1) * $perPage;

        /** @var \wpdb $wpdb */
        $wpdb = $this->wpdb;

        $invoicesTable = $wpdb->prefix . 'cosiana_invoices';

        $query = "SELECT p.*, i.invoice_no
            FROM {$this->table} p
            LEFT JOIN {$invoicesTable} i ON p.invoice_id = i.id
            WHERE p.deleted_at IS NULL";

        $countQuery = "SELECT COUNT(*)
            FROM {$this->table} p
            LEFT JOIN {$invoicesTable} i ON p.invoice_id = i.id
            WHERE p.deleted_at IS NULL";

        $params      = [];
        $countParams = [];

        if (!empty($args['where'])) {
            foreach ($args['where'] as $column => $value) {
                $sanitized = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
                $clause    = " AND p.`{$sanitized}` = %s";
                $query      .= $clause;
                $countQuery .= $clause;
                $params[]      = $value;
                $countParams[] = $value;
            }
        }

        if (!empty($args['search'])) {
            $like       = '%' . $wpdb->esc_like($args['search']) . '%';
            $searchSql  = ' AND (i.`invoice_no` LIKE %s OR p.`transaction_ref` LIKE %s)';
            $query      .= $searchSql;
            $countQuery .= $searchSql;
            $params[]      = $like;
            $params[]      = $like;
            $countParams[] = $like;
            $countParams[] = $like;
        }

        if (!empty($args['orderby'])) {
            $orderby = preg_replace('/[^a-zA-Z0-9_]/', '', $args['orderby']);
            $order   = isset($args['order']) && strtoupper($args['order']) === 'ASC' ? 'ASC' : 'DESC';
            $query  .= " ORDER BY p.`{$orderby}` {$order}";
        }

        $query   .= ' LIMIT %d OFFSET %d';
        $params[] = $perPage;
        $params[] = $offset;

        if (!empty($params)) {
            $query = $wpdb->prepare($query, ...$params);
        }

        if (!empty($countParams)) {
            $countQuery = $wpdb->prepare($countQuery, ...$countParams);
        }

        $items = $wpdb->get_results($query, ARRAY_A);
        $total = (int) $wpdb->get_var($countQuery);

        return [
            'items' => is_array($items) ? $items : [],
            'total' => $total,
        ];
    }
}
