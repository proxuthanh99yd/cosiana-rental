<?php

declare(strict_types=1);

namespace Cosiana\Repositories;

use Cosiana\Core\Database\AbstractRepository;
use Cosiana\Core\Database\SoftDeletes;

class InvoiceRepository extends AbstractRepository
{
    use SoftDeletes;
    protected function tableName(): string
    {
        return 'invoices';
    }

    /**
     * Find all invoices belonging to a contract.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByContractId(int $contractId): array
    {
        return $this->findBy('contract_id', $contractId);
    }

    /**
     * Find an invoice by its unique invoice number.
     *
     * @return array<string, mixed>|null
     */
    public function findByInvoiceNo(string $invoiceNo): ?array
    {
        return $this->findOneBy('invoice_no', $invoiceNo);
    }

    /**
     * Find all overdue invoices (pending or partial with due_date in the past).
     *
     * @return array<int, array<string, mixed>>
     */
    public function findOverdue(): array
    {
        $query = "SELECT * FROM {$this->table} WHERE status IN ('pending', 'partial') AND due_date < CURDATE() AND deleted_at IS NULL";

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Find invoices due in exactly N days from today (for reminder emails).
     * Includes contract and tenant data via JOIN.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findDueInDays(int $days): array
    {
        $contractsTable = $this->wpdb->prefix . 'cosiana_contracts';
        $tenantsTable = $this->wpdb->prefix . 'cosiana_tenants';

        $query = $this->wpdb->prepare(
            "SELECT i.*, c.contract_no, c.tenant_id, t.name AS tenant_name, t.email AS tenant_email
             FROM {$this->table} i
             LEFT JOIN {$contractsTable} c ON i.contract_id = c.id
             LEFT JOIN {$tenantsTable} t ON c.tenant_id = t.id
             WHERE i.status IN ('pending', 'partial')
               AND i.due_date = DATE_ADD(CURDATE(), INTERVAL %d DAY)
               AND i.deleted_at IS NULL",
            $days,
        );

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Find invoices due within the next N days (for dashboard alerts).
     *
     * @return array<int, array<string, mixed>>
     */
    public function findDueWithinDays(int $days): array
    {
        $contractsTable = $this->wpdb->prefix . 'cosiana_contracts';
        $tenantsTable = $this->wpdb->prefix . 'cosiana_tenants';

        $query = $this->wpdb->prepare(
            "SELECT i.*, c.contract_no, t.name AS tenant_name
             FROM {$this->table} i
             LEFT JOIN {$contractsTable} c ON i.contract_id = c.id
             LEFT JOIN {$tenantsTable} t ON c.tenant_id = t.id
             WHERE i.status IN ('pending', 'partial')
               AND i.due_date >= CURDATE()
               AND i.due_date <= DATE_ADD(CURDATE(), INTERVAL %d DAY)
               AND i.deleted_at IS NULL
             ORDER BY i.due_date ASC
             LIMIT 20",
            $days,
        );

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Count overdue invoices (past due_date, still unpaid).
     */
    public function countOverdue(): int
    {
        $query = "SELECT COUNT(*) FROM {$this->table}
                  WHERE status IN ('pending', 'partial')
                    AND due_date < CURDATE()
                    AND deleted_at IS NULL";

        return (int) $this->wpdb->get_var($query);
    }

    /**
     * Find the deposit invoice for a contract.
     *
     * @return array<string, mixed>|null
     */
    public function findDepositByContractId(int $contractId): ?array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE contract_id = %d AND type = 'deposit' AND deleted_at IS NULL LIMIT 1",
            $contractId,
        );

        $row = $this->wpdb->get_row($query, ARRAY_A);

        return is_array($row) ? $row : null;
    }

    /**
     * Find an invoice with a FOR UPDATE lock for transactional operations.
     *
     * Must be called inside an open transaction.
     *
     * @return array<string, mixed>|null
     */
    public function findForUpdate(int $id): ?array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE id = %d AND deleted_at IS NULL FOR UPDATE",
            $id,
        );

        $row = $this->wpdb->get_row($query, ARRAY_A);

        return is_array($row) ? $row : null;
    }

    /**
     * Atomically increase deposit_applied_amount on an invoice.
     *
     * Must be called inside a transaction with prior row lock.
     */
    public function increaseDepositApplied(int $id, int $amount): bool
    {
        $result = $this->wpdb->query($this->wpdb->prepare(
            "UPDATE {$this->table} SET deposit_applied_amount = deposit_applied_amount + %d, updated_at = %s WHERE id = %d",
            $amount,
            wp_date('Y-m-d H:i:s'),
            $id,
        ));

        return $result !== false;
    }

    /**
     * Update only the status of an invoice (without changing paid_amount).
     */
    public function updateStatus(int $id, string $status): bool
    {
        $result = $this->wpdb->update(
            $this->table,
            ['status' => $status, 'updated_at' => wp_date('Y-m-d H:i:s')],
            ['id' => $id],
        );

        return $result !== false;
    }

    /**
     * Update paid amount and status of an invoice.
     */
    public function updatePaidAmount(int $id, int $paidAmount, string $status): bool
    {
        return $this->update($id, [
            'paid_amount' => $paidAmount,
            'status'      => $status,
            'updated_at'  => wp_date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Get the next sequence number for invoice numbering in a given year-month.
     *
     * @param string $yearMonth Format: YYYYMM (e.g. "202401")
     */
    public function getNextSequence(string $yearMonth): int
    {
        $prefix = 'INV-' . $yearMonth . '-';
        $query = $this->wpdb->prepare(
            "SELECT invoice_no FROM {$this->table} WHERE invoice_no LIKE %s ORDER BY invoice_no DESC LIMIT 1",
            $prefix . '%',
        );
        $lastNo = $this->wpdb->get_var($query);

        if (!$lastNo) {
            return 1;
        }

        return ((int) substr($lastNo, -4)) + 1;
    }

    /**
     * Paginate invoices with JOIN to contracts for contract_no display.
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

        $contractsTable = $wpdb->prefix . 'cosiana_contracts';

        $query = "SELECT i.*, c.contract_no
            FROM {$this->table} i
            LEFT JOIN {$contractsTable} c ON i.contract_id = c.id
            WHERE i.deleted_at IS NULL";

        $countQuery = "SELECT COUNT(*)
            FROM {$this->table} i
            LEFT JOIN {$contractsTable} c ON i.contract_id = c.id
            WHERE i.deleted_at IS NULL";

        $params = [];
        $countParams = [];

        if (!empty($args['where'])) {
            foreach ($args['where'] as $column => $value) {
                $sanitized = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
                if ($sanitized === 'contract_id') {
                    $clause = " AND i.`{$sanitized}` = %s";
                } else {
                    $clause = " AND i.`{$sanitized}` = %s";
                }
                $query .= $clause;
                $countQuery .= $clause;
                $params[] = $value;
                $countParams[] = $value;
            }
        }

        if (!empty($args['search'])) {
            $like = '%' . $wpdb->esc_like($args['search']) . '%';
            $searchSql = ' AND (i.`invoice_no` LIKE %s OR c.`contract_no` LIKE %s)';
            $query .= $searchSql;
            $countQuery .= $searchSql;
            $params[] = $like;
            $params[] = $like;
            $countParams[] = $like;
            $countParams[] = $like;
        }

        if (!empty($args['orderby'])) {
            $orderby = preg_replace('/[^a-zA-Z0-9_]/', '', $args['orderby']);
            $order = isset($args['order']) && strtoupper($args['order']) === 'ASC' ? 'ASC' : 'DESC';
            $query .= " ORDER BY i.`{$orderby}` {$order}";
        }

        $query .= ' LIMIT %d OFFSET %d';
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
