<?php

declare(strict_types=1);

namespace Cosiana\Core\Database;

/**
 * Soft-delete support for repositories.
 *
 * Repositories that use this trait will:
 *  - `delete()` sets `deleted_at` instead of removing the row
 *  - `find()`, `findOrFail()`, `all()`, `count()`, `exists()`, `findBy()`, `findOneBy()`
 *     automatically exclude soft-deleted rows
 *  - `forceDelete()` performs a real DELETE
 *  - `restore()` clears `deleted_at`
 *  - `withTrashed()` returns a scoping helper that includes soft-deleted rows
 *
 * The trait expects to be used inside a class extending AbstractRepository.
 *
 * @mixin AbstractRepository
 */
trait SoftDeletes
{
    /**
     * Soft-delete a record by setting deleted_at.
     */
    public function delete(int $id): bool
    {
        $result = $this->wpdb->update(
            $this->table,
            ['deleted_at' => wp_date('Y-m-d H:i:s')],
            ['id' => $id],
        );

        return $result !== false;
    }

    /**
     * Soft-delete multiple records.
     *
     * @param int[] $ids
     */
    public function deleteMany(array $ids): int
    {
        if (empty($ids)) {
            return 0;
        }

        $sanitizedIds = implode(',', array_map('intval', $ids));
        $now = wp_date('Y-m-d H:i:s');

        $this->wpdb->query(
            "UPDATE {$this->table} SET deleted_at = '{$this->wpdb->_real_escape($now)}' WHERE id IN ({$sanitizedIds}) AND deleted_at IS NULL"
        );

        return (int) $this->wpdb->rows_affected;
    }

    /**
     * Permanently remove a record from the database.
     */
    public function forceDelete(int $id): bool
    {
        $result = $this->wpdb->delete($this->table, ['id' => $id]);

        return $result !== false;
    }

    /**
     * Restore a soft-deleted record.
     */
    public function restore(int $id): bool
    {
        $result = $this->wpdb->update(
            $this->table,
            ['deleted_at' => null],
            ['id' => $id],
        );

        return $result !== false;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE id = %d AND deleted_at IS NULL",
            $id,
        );
        $row = $this->wpdb->get_row($query, ARRAY_A);

        return is_array($row) ? $row : null;
    }

    /**
     * Find a record including soft-deleted ones.
     *
     * @return array<string, mixed>|null
     */
    public function findWithTrashed(int $id): ?array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE id = %d",
            $id,
        );
        $row = $this->wpdb->get_row($query, ARRAY_A);

        return is_array($row) ? $row : null;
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
        $args['where']['deleted_at'] = null;

        return parent::all($args);
    }

    /** @param array<string, mixed> $where */
    public function count(array $where = []): int
    {
        $where['deleted_at'] = null;

        return parent::count($where);
    }

    public function exists(int $id): bool
    {
        $query = $this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table} WHERE id = %d AND deleted_at IS NULL",
            $id,
        );

        return (int) $this->wpdb->get_var($query) > 0;
    }

    /** @return array<int, array<string, mixed>> */
    public function findBy(string $column, mixed $value): array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE `{$this->sanitizeColumnName($column)}` = %s AND deleted_at IS NULL",
            $value,
        );

        $results = $this->wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /** @return array<string, mixed>|null */
    public function findOneBy(string $column, mixed $value): ?array
    {
        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE `{$this->sanitizeColumnName($column)}` = %s AND deleted_at IS NULL LIMIT 1",
            $value,
        );

        $row = $this->wpdb->get_row($query, ARRAY_A);

        return is_array($row) ? $row : null;
    }
}
