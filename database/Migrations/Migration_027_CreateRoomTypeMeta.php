<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_027_CreateRoomTypeMeta extends Migration
{
    public function up(): string
    {
        $table = $this->table('room_type_meta');

        return "CREATE TABLE {$table} (
            meta_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            room_type_id bigint(20) unsigned NOT NULL,
            meta_key varchar(255) NOT NULL,
            meta_value longtext DEFAULT NULL,
            PRIMARY KEY (meta_id),
            INDEX idx_room_type_id (room_type_id),
            INDEX idx_meta_key (meta_key(191))
        ) DEFAULT CHARSET=utf8mb4";
    }

    public function down(): string
    {
        $table = $this->table('room_type_meta');

        return "DROP TABLE IF EXISTS {$table}";
    }
}
