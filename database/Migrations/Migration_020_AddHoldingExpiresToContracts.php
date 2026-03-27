<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_020_AddHoldingExpiresToContracts extends Migration
{
    public function up(): string
    {
        $table = $this->table('contracts');

        return "ALTER TABLE {$table}
            ADD COLUMN holding_expires_at DATETIME NULL AFTER status";
    }

    public function down(): string
    {
        $table = $this->table('contracts');

        return "ALTER TABLE {$table}
            DROP COLUMN holding_expires_at";
    }
}
