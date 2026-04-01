<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_025_AddPaymentTokenToTenants extends Migration
{
    public function up(): string
    {
        $table = $this->table('tenants');

        return "ALTER TABLE {$table}
            ADD COLUMN payment_token VARCHAR(64) DEFAULT NULL AFTER deleted_at,
            ADD UNIQUE KEY uk_payment_token (payment_token)";
    }

    public function down(): string
    {
        $table = $this->table('tenants');

        return "ALTER TABLE {$table}
            DROP INDEX uk_payment_token,
            DROP COLUMN payment_token";
    }
}
