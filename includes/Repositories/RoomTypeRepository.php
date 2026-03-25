<?php

declare(strict_types=1);

namespace Cosiana\Repositories;

use Cosiana\Core\Database\AbstractRepository;
use Cosiana\Core\Database\SoftDeletes;

class RoomTypeRepository extends AbstractRepository
{
    use SoftDeletes;
    protected function tableName(): string
    {
        return 'room_types';
    }

    /**
     * Find all room types belonging to a property.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByPropertyId(int $propertyId): array
    {
        return $this->findBy('property_id', $propertyId);
    }

    /**
     * Count room types belonging to a property.
     */
    public function countByProperty(int $propertyId): int
    {
        return $this->count(['property_id' => $propertyId]);
    }

    /**
     * Paginate room types with a JOIN to properties for the property_name column.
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

        $propertiesTable = $wpdb->prefix . 'cosiana_properties';

        $query = "SELECT rt.*, p.name AS property_name
            FROM {$this->table} rt
            LEFT JOIN {$propertiesTable} p ON rt.property_id = p.id
            WHERE rt.deleted_at IS NULL";

        $countQuery = "SELECT COUNT(*)
            FROM {$this->table} rt
            LEFT JOIN {$propertiesTable} p ON rt.property_id = p.id
            WHERE rt.deleted_at IS NULL";

        $params = [];
        $countParams = [];

        if (!empty($args['where'])) {
            foreach ($args['where'] as $column => $value) {
                $sanitized = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
                $query .= " AND rt.`{$sanitized}` = %s";
                $countQuery .= " AND rt.`{$sanitized}` = %s";
                $params[] = $value;
                $countParams[] = $value;
            }
        }

        if (!empty($args['search']) && !empty($args['search_columns'])) {
            $searchClauses = [];
            foreach ($args['search_columns'] as $column) {
                $sanitized = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
                $searchClauses[] = "rt.`{$sanitized}` LIKE %s";
                $like = '%' . $wpdb->esc_like($args['search']) . '%';
                $params[] = $like;
                $countParams[] = $like;
            }
            $searchSql = ' AND (' . implode(' OR ', $searchClauses) . ')';
            $query .= $searchSql;
            $countQuery .= $searchSql;
        }

        if (!empty($args['orderby'])) {
            $orderby = preg_replace('/[^a-zA-Z0-9_]/', '', $args['orderby']);
            $order = isset($args['order']) && strtoupper($args['order']) === 'ASC' ? 'ASC' : 'DESC';
            $query .= " ORDER BY rt.`{$orderby}` {$order}";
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
