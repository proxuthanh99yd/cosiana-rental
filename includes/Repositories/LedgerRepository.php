<?php

declare(strict_types=1);

namespace Cosiana\Repositories;

use Cosiana\Core\Database\AbstractRepository;

class LedgerRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'ledger';
    }

    /**
     * Ledger entries cannot be modified.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): bool
    {
        throw new \LogicException('Ledger entries cannot be modified.');
    }

    /**
     * Ledger entries cannot be deleted.
     */
    public function delete(int $id): bool
    {
        throw new \LogicException('Ledger entries cannot be deleted.');
    }

    /**
     * Ledger entries cannot be deleted.
     *
     * @param int[] $ids
     */
    public function deleteMany(array $ids): int
    {
        throw new \LogicException('Ledger entries cannot be deleted.');
    }

    /**
     * Find all ledger entries for a specific entity.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByEntity(string $entityType, int $entityId): array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE entity_type = %s AND entity_id = %d ORDER BY id DESC",
            $entityType,
            $entityId,
        );

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Calculate the balance for a specific entity.
     *
     * Balance = SUM(credit amounts) - SUM(debit amounts).
     */
    public function getBalance(string $entityType, int $entityId): int
    {
        $query = $this->wpdb->prepare(
            "SELECT COALESCE(SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE 0 END), 0) - COALESCE(SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE 0 END), 0) AS balance FROM {$this->table} WHERE entity_type = %s AND entity_id = %d",
            $entityType,
            $entityId,
        );

        return (int) $this->wpdb->get_var($query);
    }

    /**
     * Paginate ledger entries with optional entity_type filter.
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

        if (!empty($args['search']) && !empty($args['search_columns'])) {
            $searchClauses = [];
            foreach ($args['search_columns'] as $column) {
                $sanitized = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
                $searchClauses[] = "`{$sanitized}` LIKE %s";
                $likeValue = '%' . $this->wpdb->esc_like($args['search']) . '%';
                $params[] = $likeValue;
                $countParams[] = $likeValue;
            }
            $searchClause = ' AND (' . implode(' OR ', $searchClauses) . ')';
            $query .= $searchClause;
            $countQuery .= $searchClause;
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
