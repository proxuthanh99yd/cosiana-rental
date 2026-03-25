<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_010_CreateTransfers extends Migration
{
    public function up(): string
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = $this->table('transfers');

        return "CREATE TABLE {$table} (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    contract_id bigint(20) unsigned NOT NULL,
    from_unit_id bigint(20) unsigned NOT NULL,
    to_unit_id bigint(20) unsigned NOT NULL,
    price_diff int NOT NULL,
    effective_date date NOT NULL,
    created_at datetime NOT NULL,
      PRIMARY KEY  (id)
) {$charset};";
    }

    public function down(): string
    {
        $table = $this->table('transfers');

        return "DROP TABLE IF EXISTS {$table}";
    }
}
