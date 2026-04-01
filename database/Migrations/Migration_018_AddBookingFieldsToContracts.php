<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_018_AddBookingFieldsToContracts extends Migration
{
    public function up(): string
    {
        $table = $this->table('contracts');

        return "ALTER TABLE {$table}
            ADD COLUMN notes TEXT NULL AFTER deposit_deducted,
            ADD COLUMN deposit_method VARCHAR(20) NULL AFTER notes,
            ADD COLUMN deposit_transaction_ref VARCHAR(100) NULL AFTER deposit_method";
    }

    public function down(): string
    {
        $table = $this->table('contracts');

        return "ALTER TABLE {$table}
            DROP COLUMN notes,
            DROP COLUMN deposit_method,
            DROP COLUMN deposit_transaction_ref";
    }
}
