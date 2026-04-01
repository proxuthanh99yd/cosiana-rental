<?php

declare(strict_types=1);

namespace Cosiana\Repositories;

use Cosiana\Core\Database\AbstractRepository;
use Cosiana\Core\Database\SoftDeletes;

class TenantRepository extends AbstractRepository
{
    use SoftDeletes;
    protected function tableName(): string
    {
        return 'tenants';
    }

    /**
     * Search tenants by name or phone using LIKE.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchByNameOrPhone(string $keyword): array
    {
        if (trim($keyword) === '') {
            return [];
        }

        $like = '%' . $this->wpdb->esc_like($keyword) . '%';

        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE (`name` LIKE %s OR `phone` LIKE %s) AND deleted_at IS NULL ORDER BY `name` ASC",
            $like,
            $like,
        );

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Find a tenant by their unique payment token.
     *
     * @return array<string, mixed>|null
     */
    public function findByPaymentToken(string $token): ?array
    {
        if ($token === '') {
            return null;
        }

        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE payment_token = %s AND deleted_at IS NULL LIMIT 1",
            $token,
        );

        $row = $this->wpdb->get_row($query, ARRAY_A);

        return is_array($row) ? $row : null;
    }
}
