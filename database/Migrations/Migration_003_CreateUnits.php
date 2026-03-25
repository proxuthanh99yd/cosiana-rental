<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_003_CreateUnits extends Migration
{
    public function up(): string
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = $this->table('units');

        return "CREATE TABLE {$table} (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    room_type_id bigint(20) unsigned NOT NULL,
    code varchar(50) NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'available',
    created_at datetime NOT NULL,
    updated_at datetime NULL,
      PRIMARY KEY  (id),
    UNIQUE KEY uk_unit_code (code),
    KEY idx_room_type (room_type_id)
) {$charset};";
    }

    public function down(): string
    {
        $table = $this->table('units');

        return "DROP TABLE IF EXISTS {$table}";
    }
}
