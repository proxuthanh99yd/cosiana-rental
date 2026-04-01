<?php

declare(strict_types=1);

namespace Cosiana\Repositories;

use Cosiana\Core\Database\AbstractRepository;
use Cosiana\Core\Database\SoftDeletes;

class UnitRepository extends AbstractRepository
{
    use SoftDeletes;
    protected function tableName(): string
    {
        return 'units';
    }

    /**
     * Find all units belonging to a room type.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByRoomTypeId(int $roomTypeId): array
    {
        return $this->findBy('room_type_id', $roomTypeId);
    }

    /**
     * Find a unit by its unique code.
     *
     * @return array<string, mixed>|null
     */
    public function findByCode(string $code): ?array
    {
        return $this->findOneBy('code', $code);
    }

    /**
     * Find all units belonging to a property, with room type details.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByPropertyId(int $propertyId): array
    {
        $roomTypesTable = $this->wpdb->prefix . 'cosiana_room_types';

        $query = $this->wpdb->prepare(
            "SELECT u.*, rt.name AS room_type_name, rt.base_price, rt.price_type
             FROM {$this->table} u
             INNER JOIN {$roomTypesTable} rt ON u.room_type_id = rt.id
             WHERE rt.property_id = %d
               AND u.deleted_at IS NULL
               AND rt.deleted_at IS NULL
             ORDER BY rt.name ASC, u.code ASC",
            $propertyId,
        );

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Paginate units with JOINs to room_types and properties for display columns.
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

        $roomTypesTable  = $wpdb->prefix . 'cosiana_room_types';
        $propertiesTable = $wpdb->prefix . 'cosiana_properties';

        $query = "SELECT u.*, rt.name AS room_type_name, p.name AS property_name
            FROM {$this->table} u
            LEFT JOIN {$roomTypesTable} rt ON u.room_type_id = rt.id
            LEFT JOIN {$propertiesTable} p ON rt.property_id = p.id
            WHERE u.deleted_at IS NULL";

        $countQuery = "SELECT COUNT(*)
            FROM {$this->table} u
            LEFT JOIN {$roomTypesTable} rt ON u.room_type_id = rt.id
            LEFT JOIN {$propertiesTable} p ON rt.property_id = p.id
            WHERE u.deleted_at IS NULL";

        $params = [];
        $countParams = [];

        if (!empty($args['where'])) {
            foreach ($args['where'] as $column => $value) {
                $sanitized = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
                $query .= " AND u.`{$sanitized}` = %s";
                $countQuery .= " AND u.`{$sanitized}` = %s";
                $params[] = $value;
                $countParams[] = $value;
            }
        }

        if (!empty($args['search']) && !empty($args['search_columns'])) {
            $searchClauses = [];
            foreach ($args['search_columns'] as $column) {
                $sanitized = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
                $searchClauses[] = "u.`{$sanitized}` LIKE %s";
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
            $query .= " ORDER BY u.`{$orderby}` {$order}";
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
