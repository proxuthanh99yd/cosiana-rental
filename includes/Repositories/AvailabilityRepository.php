<?php

declare(strict_types=1);

namespace Cosiana\Repositories;

use Cosiana\Core\Database\AbstractRepository;

class AvailabilityRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'availability';
    }

    /**
     * Find availability records for a unit within a date range.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByUnitAndDateRange(int $unitId, string $startDate, string $endDate): array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE unit_id = %d AND date BETWEEN %s AND %s ORDER BY date ASC",
            $unitId,
            $startDate,
            $endDate,
        );

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Insert or update a single availability record using the UNIQUE KEY (unit_id, date).
     */
    public function upsert(int $unitId, string $date, string $status): void
    {
        $this->wpdb->query(
            $this->wpdb->prepare(
                "INSERT INTO {$this->table} (unit_id, date, status) VALUES (%d, %s, %s)
                 ON DUPLICATE KEY UPDATE status = VALUES(status)",
                $unitId,
                $date,
                $status,
            )
        );
    }

    /**
     * Bulk upsert availability for every date in a range (inclusive).
     */
    public function bulkUpsert(int $unitId, string $startDate, string $endDate, string $status): void
    {
        $current = new \DateTimeImmutable($startDate);
        $end = new \DateTimeImmutable($endDate);

        while ($current <= $end) {
            $this->upsert($unitId, $current->format('Y-m-d'), $status);
            $current = $current->modify('+1 day');
        }
    }

    /**
     * Check if a unit is available on a given date.
     *
     * A unit is considered available if no record exists (available by default)
     * or if the record has status = 'available'.
     */
    public function isAvailable(int $unitId, string $date): bool
    {
        $query = $this->wpdb->prepare(
            "SELECT status FROM {$this->table} WHERE unit_id = %d AND date = %s LIMIT 1",
            $unitId,
            $date,
        );

        $status = $this->wpdb->get_var($query);

        // No record means available by default
        if ($status === null) {
            return true;
        }

        return $status === 'available';
    }

    /**
     * Paginate availability records with a JOIN to the units table for the unit_code column.
     *
     * Supports filters:
     *   - where[unit_id]: filter by unit
     *   - where[status]: filter by status
     *   - where[month] + where[year]: filter by calendar month
     *   - search: search on unit code
     *   - orderby / order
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

        $unitsTable = $wpdb->prefix . 'cosiana_units';

        $query = "SELECT a.*, u.code AS unit_code
            FROM {$this->table} a
            LEFT JOIN {$unitsTable} u ON a.unit_id = u.id
            WHERE u.deleted_at IS NULL";

        $countQuery = "SELECT COUNT(*)
            FROM {$this->table} a
            LEFT JOIN {$unitsTable} u ON a.unit_id = u.id
            WHERE u.deleted_at IS NULL";

        $params = [];
        $countParams = [];

        // Extract month/year filters before processing standard where conditions
        $month = null;
        $year = null;

        if (!empty($args['where']['month'])) {
            $month = (int) $args['where']['month'];
            unset($args['where']['month']);
        }

        if (!empty($args['where']['year'])) {
            $year = (int) $args['where']['year'];
            unset($args['where']['year']);
        }

        // Apply month/year date range filter
        if ($month !== null && $year !== null) {
            $startOfMonth = sprintf('%04d-%02d-01', $year, $month);
            $endOfMonth = date('Y-m-t', mktime(0, 0, 0, $month, 1, $year));
            $query .= " AND a.date BETWEEN %s AND %s";
            $countQuery .= " AND a.date BETWEEN %s AND %s";
            $params[] = $startOfMonth;
            $params[] = $endOfMonth;
            $countParams[] = $startOfMonth;
            $countParams[] = $endOfMonth;
        }

        // Standard where conditions
        if (!empty($args['where'])) {
            foreach ($args['where'] as $column => $value) {
                $sanitized = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
                $query .= " AND a.`{$sanitized}` = %s";
                $countQuery .= " AND a.`{$sanitized}` = %s";
                $params[] = $value;
                $countParams[] = $value;
            }
        }

        // Search on unit code
        if (!empty($args['search'])) {
            $like = '%' . $wpdb->esc_like($args['search']) . '%';
            $query .= " AND u.code LIKE %s";
            $countQuery .= " AND u.code LIKE %s";
            $params[] = $like;
            $countParams[] = $like;
        }

        // Order by
        if (!empty($args['orderby'])) {
            $orderby = preg_replace('/[^a-zA-Z0-9_]/', '', $args['orderby']);
            $order = isset($args['order']) && strtoupper($args['order']) === 'ASC' ? 'ASC' : 'DESC';

            // Map column names to their table aliases
            $columnMap = [
                'unit_code' => 'u.code',
                'date'      => 'a.date',
                'status'    => 'a.status',
            ];

            $orderColumn = $columnMap[$orderby] ?? "a.`{$orderby}`";
            $query .= " ORDER BY {$orderColumn} {$order}";
        } else {
            $query .= " ORDER BY a.date DESC";
        }

        // Pagination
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
