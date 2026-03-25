<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_006_CreateContracts extends Migration
{
    public function up(): string
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = $this->table('contracts');

        return "CREATE TABLE {$table} (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    reservation_id bigint(20) unsigned NULL,
    unit_id bigint(20) unsigned NOT NULL,
    tenant_id bigint(20) unsigned NOT NULL,
    contract_no varchar(50) NOT NULL,
    start_date date NOT NULL,
    end_date date NOT NULL,
    rent_amount int NOT NULL,
    deposit_amount int NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'active',
    created_by bigint(20) unsigned NULL,
    created_at datetime NOT NULL,
    updated_at datetime NULL,
      PRIMARY KEY  (id),
    UNIQUE KEY uk_contract_no (contract_no),
    KEY idx_unit (unit_id),
    KEY idx_tenant (tenant_id)
) {$charset};";
    }

    public function down(): string
    {
        $table = $this->table('contracts');

        return "DROP TABLE IF EXISTS {$table}";
    }
}
