<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_019_AddTypeAndDepositAppliedToInvoices extends Migration
{
    public function up(): string
    {
        $table = $this->table('invoices');

        return "ALTER TABLE {$table}
            ADD COLUMN type VARCHAR(20) NOT NULL DEFAULT 'rent' AFTER invoice_no,
            ADD COLUMN deposit_applied_amount INT NOT NULL DEFAULT 0 AFTER paid_amount,
            ADD INDEX idx_contract_type (contract_id, type)";
    }

    public function down(): string
    {
        $table = $this->table('invoices');

        return "ALTER TABLE {$table}
            DROP INDEX idx_contract_type,
            DROP COLUMN type,
            DROP COLUMN deposit_applied_amount";
    }
}
