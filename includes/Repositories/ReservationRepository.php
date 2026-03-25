<?php

declare(strict_types=1);

namespace Cosiana\Repositories;

use Cosiana\Core\Database\AbstractRepository;
use Cosiana\Core\Database\SoftDeletes;

class ReservationRepository extends AbstractRepository
{
    use SoftDeletes;
    protected function tableName(): string
    {
        return 'reservations';
    }

    /**
     * Find all reservations for a given unit.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByUnitId(int $unitId): array
    {
        return $this->findBy('unit_id', $unitId);
    }

    /**
     * Find active (pending or confirmed) reservations for a unit.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findActiveByUnitId(int $unitId): array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE unit_id = %d AND status IN ('pending', 'confirmed') AND deleted_at IS NULL",
            $unitId,
        );

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Find all pending reservations whose holding period has expired.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findExpiredHoldings(): array
    {
        $query = "SELECT * FROM {$this->table}
            WHERE status = 'pending'
            AND holding_expires_at IS NOT NULL
            AND holding_expires_at < NOW()
            AND deleted_at IS NULL";

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Paginate reservations with JOINs to units and tenants for display columns.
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

        $query = "SELECT r.*, u.code AS unit_code, t.name AS tenant_name
            FROM {$this->table} r
            LEFT JOIN {$unitsTable} u ON r.unit_id = u.id
            LEFT JOIN {$tenantsTable} t ON r.tenant_id = t.id
            WHERE r.deleted_at IS NULL";

        $countQuery = "SELECT COUNT(*)
            FROM {$this->table} r
            LEFT JOIN {$unitsTable} u ON r.unit_id = u.id
            LEFT JOIN {$tenantsTable} t ON r.tenant_id = t.id
            WHERE r.deleted_at IS NULL";

        $params = [];
        $countParams = [];

        if (!empty($args['where'])) {
            foreach ($args['where'] as $column => $value) {
                $sanitized = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
                $query .= " AND r.`{$sanitized}` = %s";
                $countQuery .= " AND r.`{$sanitized}` = %s";
                $params[] = $value;
                $countParams[] = $value;
            }
        }

        if (!empty($args['search'])) {
            $like = '%' . $wpdb->esc_like($args['search']) . '%';
            $searchSql = ' AND (u.code LIKE %s OR t.name LIKE %s)';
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
            $query .= " ORDER BY r.`{$orderby}` {$order}";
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
