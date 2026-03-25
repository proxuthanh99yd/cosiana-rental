<?php

declare(strict_types=1);

namespace Cosiana\Core\Validation\Rules;

class ExistsRule implements RuleInterface
{
    public function __construct(
        private readonly \wpdb $wpdb,
        private readonly string $table,
        private readonly string $column = 'id',
    ) {
    }

    public function passes(string $field, mixed $value, array $data): bool
    {
        $count = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->table} WHERE {$this->column} = %s",
                $value,
            ),
        );

        return (int) $count > 0;
    }

    public function message(string $field): string
    {
        return sprintf(
            __('The selected %s does not exist.', 'cosiana-rental'),
            $field,
        );
    }
}
