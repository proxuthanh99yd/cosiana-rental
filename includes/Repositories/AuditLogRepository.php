<?php

declare(strict_types=1);

namespace Cosiana\Repositories;

use Cosiana\Core\Database\AbstractRepository;

class AuditLogRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'audit_logs';
    }

    /**
     * Audit logs cannot be modified.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): bool
    {
        throw new \LogicException('Audit log entries cannot be modified.');
    }

    /**
     * Audit logs cannot be deleted.
     */
    public function delete(int $id): bool
    {
        throw new \LogicException('Audit log entries cannot be deleted.');
    }

    /**
     * Audit logs cannot be deleted.
     *
     * @param int[] $ids
     */
    public function deleteMany(array $ids): int
    {
        throw new \LogicException('Audit log entries cannot be deleted.');
    }

    /**
     * Find all audit log entries for a specific entity.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByEntity(string $entity, int $entityId): array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE entity = %s AND entity_id = %d ORDER BY id DESC",
            $entity,
            $entityId,
        );

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Find audit log entries for multiple entity-type/ID pairs.
     *
     * Returns a unified, newest-first list capped at $limit rows.
     *
     * @param array<int, array{entity: string, ids: int[]}> $entityGroups
     * @return array<int, array<string, mixed>>
     */
    public function findByMultipleEntities(array $entityGroups, int $limit = 50): array
    {
        $clauses = [];
        $params  = [];

        foreach ($entityGroups as $group) {
            $entity = (string) $group['entity'];
            $ids    = array_map('intval', $group['ids']);

            if (empty($ids)) {
                continue;
            }

            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            $clauses[]    = "(entity = %s AND entity_id IN ($placeholders))";
            $params[]     = $entity;
            foreach ($ids as $id) {
                $params[] = $id;
            }
        }

        if (empty($clauses)) {
            return [];
        }

        $where = implode(' OR ', $clauses);
        $params[] = $limit;

        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE $where ORDER BY id DESC LIMIT %d",
            ...$params,
        );

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Paginate audit log entries with optional entity filter.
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

        $query = "SELECT * FROM {$this->table} WHERE 1=1";
        $countQuery = "SELECT COUNT(*) FROM {$this->table} WHERE 1=1";
        $params = [];
        $countParams = [];

        if (!empty($args['where'])) {
            foreach ($args['where'] as $column => $value) {
                $sanitized = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
                $clause = " AND `{$sanitized}` = %s";
                $query .= $clause;
                $countQuery .= $clause;
                $params[] = $value;
                $countParams[] = $value;
            }
        }

        if (!empty($args['search'])) {
            $like = '%' . $this->wpdb->esc_like($args['search']) . '%';
            $searchSql = ' AND (`action` LIKE %s OR `entity` LIKE %s)';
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
            $query .= " ORDER BY `{$orderby}` {$order}";
        }

        $query .= ' LIMIT %d OFFSET %d';
        $params[] = $perPage;
        $params[] = $offset;

        if (!empty($params)) {
            $query = $this->wpdb->prepare($query, ...$params);
        }

        if (!empty($countParams)) {
            $countQuery = $this->wpdb->prepare($countQuery, ...$countParams);
        }

        $items = $this->wpdb->get_results($query, ARRAY_A);
        $total = (int) $this->wpdb->get_var($countQuery);

        return [
            'items' => is_array($items) ? $items : [],
            'total' => $total,
        ];
    }
}
