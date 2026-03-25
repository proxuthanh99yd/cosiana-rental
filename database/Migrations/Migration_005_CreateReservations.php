<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_005_CreateReservations extends Migration
{
    public function up(): string
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = $this->table('reservations');

        return "CREATE TABLE {$table} (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    unit_id bigint(20) unsigned NOT NULL,
    tenant_id bigint(20) unsigned NOT NULL,
    start_date date NOT NULL,
    end_date date NOT NULL,
    deposit_amount int NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'pending',
    holding_expires_at datetime NULL,
    created_at datetime NOT NULL,
    updated_at datetime NULL,
      PRIMARY KEY  (id),
    KEY idx_unit (unit_id),
    KEY idx_tenant (tenant_id),
    KEY idx_status (status)
) {$charset};";
    }

    public function down(): string
    {
        $table = $this->table('reservations');

        return "DROP TABLE IF EXISTS {$table}";
    }
}
