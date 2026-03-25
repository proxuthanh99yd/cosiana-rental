<?php

declare(strict_types=1);

namespace Cosiana\Core\Validation\Rules;

class UniqueRule implements RuleInterface
{
    public function __construct(
        private readonly string $table,
        private readonly string $column,
        private readonly ?int $exceptId = null
    ) {
    }

    public function passes(string $field, mixed $value, array $data): bool
    {
        global $wpdb;

        $sql = $wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table} WHERE {$this->column} = %s",
            (string) $value
        );

        if ($this->exceptId !== null) {
            $sql .= $wpdb->prepare(' AND id != %d', $this->exceptId);
        }

        return (int) $wpdb->get_var($sql) === 0;
    }

    public function message(string $field): string
    {
        return sprintf(__('The %s has already been taken.', 'cosiana-rental'), $field);
    }
}
