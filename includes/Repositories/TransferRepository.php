<?php

declare(strict_types=1);

namespace Cosiana\Repositories;

use Cosiana\Core\Database\AbstractRepository;
use Cosiana\Core\Database\SoftDeletes;

class TransferRepository extends AbstractRepository
{
    use SoftDeletes;
    protected function tableName(): string
    {
        return 'transfers';
    }

    /**
     * Find all transfer records for a given contract.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByContractId(int $contractId): array
    {
        return $this->findBy('contract_id', $contractId);
    }

    /**
     * Paginate transfers with JOINs to contracts and units for display columns.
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
        $unitsTable     = $wpdb->prefix . 'cosiana_units';

        $baseJoin = "FROM {$this->table} t
            LEFT JOIN {$contractsTable} c ON t.contract_id = c.id
            LEFT JOIN {$unitsTable} uf ON t.from_unit_id = uf.id
            LEFT JOIN {$unitsTable} ut ON t.to_unit_id = ut.id
            WHERE t.deleted_at IS NULL";

        $query = "SELECT t.*, c.contract_no, uf.code AS from_unit_code, ut.code AS to_unit_code
            {$baseJoin}";

        $countQuery = "SELECT COUNT(*) {$baseJoin}";

        $params      = [];
        $countParams = [];

        if (!empty($args['where'])) {
            foreach ($args['where'] as $column => $value) {
                $sanitized = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
                $query      .= " AND t.`{$sanitized}` = %s";
                $countQuery .= " AND t.`{$sanitized}` = %s";
                $params[]      = $value;
                $countParams[] = $value;
            }
        }

        if (!empty($args['search'])) {
            $like       = '%' . $wpdb->esc_like($args['search']) . '%';
            $searchSql  = ' AND (c.contract_no LIKE %s OR uf.code LIKE %s OR ut.code LIKE %s)';
            $query      .= $searchSql;
            $countQuery .= $searchSql;
            $params[]      = $like;
            $params[]      = $like;
            $params[]      = $like;
            $countParams[] = $like;
            $countParams[] = $like;
            $countParams[] = $like;
        }

        if (!empty($args['orderby'])) {
            $orderby = preg_replace('/[^a-zA-Z0-9_]/', '', $args['orderby']);
            $order   = isset($args['order']) && strtoupper($args['order']) === 'ASC' ? 'ASC' : 'DESC';
            $query   .= " ORDER BY t.`{$orderby}` {$order}";
        }

        $query    .= ' LIMIT %d OFFSET %d';
        $params[]  = $perPage;
        $params[]  = $offset;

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
