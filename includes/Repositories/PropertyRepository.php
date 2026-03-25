<?php

declare(strict_types=1);

namespace Cosiana\Repositories;

use Cosiana\Core\Database\AbstractRepository;
use Cosiana\Core\Database\SoftDeletes;

class PropertyRepository extends AbstractRepository
{
    use SoftDeletes;
    protected function tableName(): string
    {
        return 'properties';
    }

    /**
     * Search properties by name using LIKE.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchByName(string $keyword): array
    {
        if (trim($keyword) === '') {
            return [];
        }

        $like = '%' . $this->wpdb->esc_like($keyword) . '%';

        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE `name` LIKE %s AND deleted_at IS NULL ORDER BY `name` ASC",
            $like,
        );

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }
}
