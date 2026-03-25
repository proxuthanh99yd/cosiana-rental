<?php

declare(strict_types=1);

namespace Cosiana\Database;

abstract class Migration
{
    protected string $prefix = '';

    public function setPrefix(string $prefix): void
    {
        $this->prefix = $prefix;
    }

    /**
     * Return the SQL for this migration.
     * Use $this->table('name') to get the prefixed table name.
     */
    abstract public function up(): string;

    public function down(): string
    {
        return '';
    }

    /**
     * Get a prefixed table name (e.g. wp_cosiana_properties).
     */
    protected function table(string $name): string
    {
        return $this->prefix . $name;
    }

    public function version(): string
    {
        $class = (new \ReflectionClass($this))->getShortName();
        if (preg_match('/^Migration_(\d+)_/', $class, $matches)) {
            return $matches[1];
        }
        throw new \LogicException(
            sprintf('Migration class "%s" must follow naming: Migration_NNN_Description', $class)
        );
    }
}
