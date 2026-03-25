<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_011_CreateAvailability extends Migration
{
    public function up(): string
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = $this->table('availability');

        return "CREATE TABLE {$table} (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    unit_id bigint(20) unsigned NOT NULL,
    date date NOT NULL,
    status varchar(20) NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uk_unit_date (unit_id,date),
      KEY idx_unit (unit_id)
) {$charset};";
    }

    public function down(): string
    {
        $table = $this->table('availability');

        return "DROP TABLE IF EXISTS {$table}";
    }
}
