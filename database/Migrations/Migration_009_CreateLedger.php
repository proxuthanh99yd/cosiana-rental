<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_009_CreateLedger extends Migration
{
    public function up(): string
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = $this->table('ledger');

        return "CREATE TABLE {$table} (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    entity_type varchar(20) NOT NULL,
    entity_id bigint(20) unsigned NOT NULL,
    entry_type varchar(10) NOT NULL,
    amount int NOT NULL,
    description varchar(255) NULL,
    created_at datetime NOT NULL,
      PRIMARY KEY  (id),
      KEY idx_entity (entity_type,entity_id)
) {$charset};";
    }

    public function down(): string
    {
        $table = $this->table('ledger');

        return "DROP TABLE IF EXISTS {$table}";
    }
}
