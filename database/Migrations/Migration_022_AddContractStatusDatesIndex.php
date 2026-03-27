<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_022_AddContractStatusDatesIndex extends Migration
{
    public function up(): string
    {
        $table = $this->table('contracts');

        return "ALTER TABLE {$table}
            ADD INDEX idx_status_dates (status, start_date, end_date)";
    }

    public function down(): string
    {
        $table = $this->table('contracts');

        return "ALTER TABLE {$table}
            DROP INDEX idx_status_dates";
    }
}
