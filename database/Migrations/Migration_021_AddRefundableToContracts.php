<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_021_AddRefundableToContracts extends Migration
{
    public function up(): string
    {
        $table = $this->table('contracts');

        return "ALTER TABLE {$table}
            ADD COLUMN refundable_amount INT NOT NULL DEFAULT 0 AFTER deposit_amount";
    }

    public function down(): string
    {
        $table = $this->table('contracts');

        return "ALTER TABLE {$table}
            DROP COLUMN refundable_amount";
    }
}
