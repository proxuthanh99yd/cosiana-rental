<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_013_AddSoftDeletes extends Migration
{
    public function up(): string
    {
        $tables = [
            $this->table('properties'),
            $this->table('room_types'),
            $this->table('units'),
            $this->table('tenants'),
            $this->table('reservations'),
            $this->table('contracts'),
            $this->table('invoices'),
            $this->table('payments'),
            $this->table('transfers'),
        ];

        $statements = [];
        foreach ($tables as $table) {
            $statements[] = "ALTER TABLE {$table} ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL";
        }

        return implode(";\n", $statements);
    }

    public function down(): string
    {
        $tables = [
            $this->table('properties'),
            $this->table('room_types'),
            $this->table('units'),
            $this->table('tenants'),
            $this->table('reservations'),
            $this->table('contracts'),
            $this->table('invoices'),
            $this->table('payments'),
            $this->table('transfers'),
        ];

        $statements = [];
        foreach ($tables as $table) {
            $statements[] = "ALTER TABLE {$table} DROP COLUMN deleted_at";
        }

        return implode(";\n", $statements);
    }
}
