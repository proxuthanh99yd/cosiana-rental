<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_016_DropUnitStatusColumn extends Migration
{
    public function up(): string
    {
        $table = $this->table('units');

        return "ALTER TABLE {$table}
            DROP COLUMN status";
    }

    public function down(): string
    {
        $table = $this->table('units');

        return "ALTER TABLE {$table}
            ADD COLUMN status varchar(20) NOT NULL DEFAULT 'available' AFTER code";
    }
}
