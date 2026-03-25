<?php

declare(strict_types=1);

namespace Cosiana\Repositories;

use Cosiana\Core\Database\AbstractRepository;
use Cosiana\Core\Database\SoftDeletes;

class ContractRepository extends AbstractRepository
{
    use SoftDeletes;
    protected function tableName(): string
    {
        return 'contracts';
    }

    /**
     * Find a contract by its unique contract number.
     *
     * @return array<string, mixed>|null
     */
    public function findByContractNo(string $contractNo): ?array
    {
        return $this->findOneBy('contract_no', $contractNo);
    }

    /**
     * Find the active contract for a given unit.
     *
     * @return array<string, mixed>|null
     */
    public function findActiveByUnitId(int $unitId): ?array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE unit_id = %d AND status = 'active' AND deleted_at IS NULL LIMIT 1",
            $unitId,
        );

        $row = $this->wpdb->get_row($query, ARRAY_A);

        return is_array($row) ? $row : null;
    }

    /**
     * Check whether a unit already has an active contract.
     */
    public function hasActiveContract(int $unitId): bool
    {
        return $this->findActiveByUnitId($unitId) !== null;
    }

    /**
     * Get the next sequence number for contract numbering in a given year.
     */
    public function getNextSequence(int $year): int
    {
        $prefix = sprintf('CSN-%04d-', $year);

        $query = $this->wpdb->prepare(
            "SELECT contract_no FROM {$this->table} WHERE contract_no LIKE %s ORDER BY contract_no DESC LIMIT 1",
            $prefix . '%',
        );

        $lastNo = $this->wpdb->get_var($query);

        if (!$lastNo) {
            return 1;
        }

        return ((int) substr($lastNo, 9, 4)) + 1;
    }

    /**
     * Find all active contracts whose end_date has passed.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findExpiredContracts(): array
    {
        $query = "SELECT * FROM {$this->table}
            WHERE status = 'active'
            AND end_date < CURDATE()
            AND deleted_at IS NULL";

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Paginate contracts with JOINs to units and tenants for display columns.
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

        $unitsTable   = $wpdb->prefix . 'cosiana_units';
        $tenantsTable = $wpdb->prefix . 'cosiana_tenants';

        $query = "SELECT c.*, u.code AS unit_code, t.name AS tenant_name
            FROM {$this->table} c
            LEFT JOIN {$unitsTable} u ON c.unit_id = u.id
            LEFT JOIN {$tenantsTable} t ON c.tenant_id = t.id
            WHERE c.deleted_at IS NULL";

        $countQuery = "SELECT COUNT(*)
            FROM {$this->table} c
            LEFT JOIN {$unitsTable} u ON c.unit_id = u.id
            LEFT JOIN {$tenantsTable} t ON c.tenant_id = t.id
            WHERE c.deleted_at IS NULL";

        $params = [];
        $countParams = [];

        if (!empty($args['where'])) {
            foreach ($args['where'] as $column => $value) {
                $sanitized = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
                $query .= " AND c.`{$sanitized}` = %s";
                $countQuery .= " AND c.`{$sanitized}` = %s";
                $params[] = $value;
                $countParams[] = $value;
            }
        }

        if (!empty($args['search'])) {
            $like = '%' . $wpdb->esc_like($args['search']) . '%';
            $searchSql = ' AND (c.contract_no LIKE %s OR u.code LIKE %s OR t.name LIKE %s)';
            $query .= $searchSql;
            $countQuery .= $searchSql;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $countParams[] = $like;
            $countParams[] = $like;
            $countParams[] = $like;
        }

        if (!empty($args['orderby'])) {
            $orderby = preg_replace('/[^a-zA-Z0-9_]/', '', $args['orderby']);
            $order = isset($args['order']) && strtoupper($args['order']) === 'ASC' ? 'ASC' : 'DESC';
            $query .= " ORDER BY c.`{$orderby}` {$order}";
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
