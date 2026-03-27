<?php

declare(strict_types=1);

namespace Cosiana\Core\Database;

use Cosiana\Core\Exceptions\EntityNotFoundException;

abstract class AbstractRepository
{
    protected \wpdb $wpdb;
    protected string $table;

    public function __construct(\wpdb $wpdb, string $tablePrefix)
    {
        $this->wpdb = $wpdb;
        $this->table = $wpdb->prefix . $tablePrefix . $this->tableName();
    }

    abstract protected function tableName(): string;

    public function getWpdb(): \wpdb
    {
        return $this->wpdb;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE id = %d",
            $id,
        );
        $row = $this->wpdb->get_row($query, ARRAY_A);

        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed> */
    public function findOrFail(int $id): array
    {
        $row = $this->find($id);

        if ($row === null) {
            throw new EntityNotFoundException($this->tableName(), $id);
        }

        return $row;
    }

    /**
     * @param array{
     *     where?: array<string, mixed>,
     *     orderby?: string,
     *     order?: string,
     *     limit?: int,
     *     offset?: int,
     *     search?: string,
     *     search_columns?: string[],
     * } $args
     * @return array<int, array<string, mixed>>
     */
    public function all(array $args = []): array
    {
        $query = "SELECT * FROM {$this->table} WHERE 1=1";
        $params = [];

        if (!empty($args['where'])) {
            foreach ($args['where'] as $column => $value) {
                if ($value === null) {
                    $query .= " AND `{$this->sanitizeColumnName($column)}` IS NULL";
                } else {
                    $query .= " AND `{$this->sanitizeColumnName($column)}` = %s";
                    $params[] = $value;
                }
            }
        }

        if (!empty($args['search']) && !empty($args['search_columns'])) {
            $searchClauses = [];
            foreach ($args['search_columns'] as $column) {
                $searchClauses[] = "`{$this->sanitizeColumnName($column)}` LIKE %s";
                $params[] = '%' . $this->wpdb->esc_like($args['search']) . '%';
            }
            $query .= ' AND (' . implode(' OR ', $searchClauses) . ')';
        }

        if (!empty($args['orderby'])) {
            $orderby = $this->sanitizeColumnName($args['orderby']);
            $order = isset($args['order']) && strtoupper($args['order']) === 'ASC' ? 'ASC' : 'DESC';
            $query .= " ORDER BY `{$orderby}` {$order}";
        }

        if (isset($args['limit'])) {
            $query .= ' LIMIT %d';
            $params[] = (int) $args['limit'];

            if (isset($args['offset'])) {
                $query .= ' OFFSET %d';
                $params[] = (int) $args['offset'];
            }
        }

        if (!empty($params)) {
            $query = $this->wpdb->prepare($query, ...$params);
        }

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /** @param array<string, mixed> $data */
    public function insert(array $data): int
    {
        $result = $this->wpdb->insert($this->table, $data);

        if ($result === false) {
            throw new \RuntimeException(
                sprintf('Failed to insert into %s: %s', $this->table, $this->wpdb->last_error),
            );
        }

        return (int) $this->wpdb->insert_id;
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): bool
    {
        $result = $this->wpdb->update($this->table, $data, ['id' => $id]);

        return $result !== false;
    }

    public function delete(int $id): bool
    {
        $result = $this->wpdb->delete($this->table, ['id' => $id]);

        return $result !== false;
    }

    /** @param array<string, mixed> $where */
    public function count(array $where = []): int
    {
        $query = "SELECT COUNT(*) FROM {$this->table} WHERE 1=1";
        $params = [];

        foreach ($where as $column => $value) {
            if ($value === null) {
                $query .= " AND `{$this->sanitizeColumnName($column)}` IS NULL";
            } else {
                $query .= " AND `{$this->sanitizeColumnName($column)}` = %s";
                $params[] = $value;
            }
        }

        if (!empty($params)) {
            $query = $this->wpdb->prepare($query, ...$params);
        }

        return (int) $this->wpdb->get_var($query);
    }

    public function exists(int $id): bool
    {
        $query = $this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table} WHERE id = %d",
            $id,
        );

        return (int) $this->wpdb->get_var($query) > 0;
    }

    /**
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

        $countWhere = $args['where'] ?? [];
        $items = $this->all(array_merge($args, [
            'limit'  => $perPage,
            'offset' => $offset,
        ]));

        $total = $this->countFiltered($args);

        return [
            'items' => $items,
            'total' => $total,
        ];
    }

    /**
     * @param array<string, mixed> $args
     */
    private function countFiltered(array $args): int
    {
        $query = "SELECT COUNT(*) FROM {$this->table} WHERE 1=1";
        $params = [];

        if (!empty($args['where'])) {
            foreach ($args['where'] as $column => $value) {
                if ($value === null) {
                    $query .= " AND `{$this->sanitizeColumnName($column)}` IS NULL";
                } else {
                    $query .= " AND `{$this->sanitizeColumnName($column)}` = %s";
                    $params[] = $value;
                }
            }
        }

        if (!empty($args['search']) && !empty($args['search_columns'])) {
            $searchClauses = [];
            foreach ($args['search_columns'] as $column) {
                $searchClauses[] = "`{$this->sanitizeColumnName($column)}` LIKE %s";
                $params[] = '%' . $this->wpdb->esc_like($args['search']) . '%';
            }
            $query .= ' AND (' . implode(' OR ', $searchClauses) . ')';
        }

        if (!empty($params)) {
            $query = $this->wpdb->prepare($query, ...$params);
        }

        return (int) $this->wpdb->get_var($query);
    }

    /** @return array<int, array<string, mixed>> */
    public function findBy(string $column, mixed $value): array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE `{$this->sanitizeColumnName($column)}` = %s",
            $value,
        );

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /** @return array<string, mixed>|null */
    public function findOneBy(string $column, mixed $value): ?array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE `{$this->sanitizeColumnName($column)}` = %s LIMIT 1",
            $value,
        );

        $row = $this->wpdb->get_row($query, ARRAY_A);

        return is_array($row) ? $row : null;
    }

    /** @param int[] $ids */
    public function deleteMany(array $ids): int
    {
        if (empty($ids)) {
            return 0;
        }

        $sanitizedIds = implode(',', array_map('intval', $ids));

        $this->wpdb->query("DELETE FROM {$this->table} WHERE id IN ({$sanitizedIds})");

        return (int) $this->wpdb->rows_affected;
    }

    public function getTable(): string
    {
        return $this->table;
    }

    protected function sanitizeColumnName(string $column): string
    {
        return preg_replace('/[^a-zA-Z0-9_]/', '', $column);
    }
}
