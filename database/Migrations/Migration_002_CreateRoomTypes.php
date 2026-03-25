<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_002_CreateRoomTypes extends Migration
{
    public function up(): string
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = $this->table('room_types');

        return "CREATE TABLE {$table} (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    property_id bigint(20) unsigned NOT NULL,
    name varchar(255) NOT NULL,
    base_price int NOT NULL,
    created_at datetime NOT NULL,
    updated_at datetime NULL,
      PRIMARY KEY  (id),
    KEY idx_property (property_id)
) {$charset};";
    }

    public function down(): string
    {
        $table = $this->table('room_types');

        return "DROP TABLE IF EXISTS {$table}";
    }
}
