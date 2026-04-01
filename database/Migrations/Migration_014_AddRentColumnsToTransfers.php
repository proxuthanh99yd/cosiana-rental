<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_014_AddRentColumnsToTransfers extends Migration
{
    public function up(): string
    {
        $table = $this->table('transfers');

        return "ALTER TABLE {$table}
            ADD COLUMN old_rent int NOT NULL DEFAULT 0 AFTER price_diff,
            ADD COLUMN new_rent int NOT NULL DEFAULT 0 AFTER old_rent";
    }

    public function down(): string
    {
        $table = $this->table('transfers');

        return "ALTER TABLE {$table}
            DROP COLUMN old_rent,
            DROP COLUMN new_rent";
    }
}
