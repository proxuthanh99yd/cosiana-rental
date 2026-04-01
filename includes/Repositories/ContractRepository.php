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
     * Atomically increase refundable_amount.
     */
    public function atomicIncreaseRefundable(int $id, int $amount): bool
    {
        $result = $this->wpdb->query($this->wpdb->prepare(
            "UPDATE {$this->table} SET refundable_amount = refundable_amount + %d, updated_at = %s WHERE id = %d AND deleted_at IS NULL",
            $amount,
            wp_date('Y-m-d H:i:s'),
            $id,
        ));

        return $result !== false;
    }

    /**
     * Atomically decrease refundable_amount with a safety guard.
     *
     * Uses WHERE refundable_amount >= %d to prevent over-decreasing
     * in case of concurrent requests (race condition protection).
     *
     * @return bool True if the update was applied (sufficient balance), false otherwise.
     */
    public function atomicDecreaseRefundable(int $id, int $amount): bool
    {
        $result = $this->wpdb->query($this->wpdb->prepare(
            "UPDATE {$this->table} SET refundable_amount = refundable_amount - %d, updated_at = %s WHERE id = %d AND refundable_amount >= %d AND deleted_at IS NULL",
            $amount,
            wp_date('Y-m-d H:i:s'),
            $id,
            $amount,
        ));

        return $result > 0;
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
     * Check whether a unit already has an active or booking contract.
     */
    public function hasActiveContract(int $unitId): bool
    {
        return $this->findActiveByUnitId($unitId) !== null;
    }

    /**
     * Check if a unit has any active/booking contract overlapping with a date range.
     *
     * Booking contracts with expired holding are excluded.
     */
    public function hasOverlappingContract(int $unitId, string $startDate, string $endDate, ?int $excludeId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM {$this->table}
            WHERE unit_id = %d
              AND status IN ('booking', 'active')
              AND start_date <= %s
              AND end_date >= %s
              AND (holding_expires_at IS NULL OR holding_expires_at > NOW())
              AND deleted_at IS NULL";

        $params = [$unitId, $endDate, $startDate];

        if ($excludeId !== null) {
            $sql .= ' AND id != %d';
            $params[] = $excludeId;
        }

        return (int) $this->wpdb->get_var($this->wpdb->prepare($sql, ...$params)) > 0;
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
     * Find active contracts expiring within a given number of days.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findExpiringWithin(int $days): array
    {
        $query = $this->wpdb->prepare(
            "SELECT c.*, u.code AS unit_code, t.name AS tenant_name
             FROM {$this->table} c
             LEFT JOIN {$this->wpdb->prefix}cosiana_units u ON c.unit_id = u.id
             LEFT JOIN {$this->wpdb->prefix}cosiana_tenants t ON c.tenant_id = t.id
             WHERE c.status = 'active'
               AND c.end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL %d DAY)
               AND c.deleted_at IS NULL
             ORDER BY c.end_date ASC",
            $days,
        );

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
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
     * Find contracts overlapping a date range for units in a given property.
     *
     * Used by the booking calendar to show occupancy.
     *
     * @return array<int, array<string, mixed>>
     */
    /**
     * @param list<string> $statuses Contract statuses to include (default: booking, active).
     * @return array<int, array<string, mixed>>
     */
    public function findByPropertyAndDateRange(
        int $propertyId,
        string $startDate,
        string $endDate,
        array $statuses = ['booking', 'active'],
    ): array {
        $unitsTable     = $this->wpdb->prefix . 'cosiana_units';
        $roomTypesTable = $this->wpdb->prefix . 'cosiana_room_types';
        $tenantsTable   = $this->wpdb->prefix . 'cosiana_tenants';

        // Build safe IN clause for statuses
        $allowed = ['booking', 'active', 'terminated', 'expired'];
        $safe = array_intersect($statuses, $allowed);
        if (empty($safe)) {
            $safe = ['booking', 'active'];
        }
        $placeholders = implode(',', array_fill(0, count($safe), '%s'));

        $params = array_merge(
            [$propertyId, $endDate, $startDate],
            $safe,
        );

        $query = $this->wpdb->prepare(
            "SELECT c.id, c.unit_id, c.start_date, c.end_date, c.status, c.rent_amount,
                    t.name AS tenant_name
             FROM {$this->table} c
             INNER JOIN {$unitsTable} u ON c.unit_id = u.id
             INNER JOIN {$roomTypesTable} rt ON u.room_type_id = rt.id
             LEFT JOIN {$tenantsTable} t ON c.tenant_id = t.id
             WHERE rt.property_id = %d
               AND c.start_date <= %s
               AND c.end_date >= %s
               AND c.status IN ({$placeholders})
               AND c.deleted_at IS NULL
             ORDER BY c.start_date ASC",
            ...$params,
        );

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
