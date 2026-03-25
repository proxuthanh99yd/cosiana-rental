<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_004_CreateTenants extends Migration
{
    public function up(): string
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = $this->table('tenants');

        return "CREATE TABLE {$table} (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    name varchar(255) NOT NULL,
    phone varchar(20) NULL,
    email varchar(255) NULL,
    id_number varbinary(255) NULL,
    created_at datetime NOT NULL,
    updated_at datetime NULL,
      PRIMARY KEY  (id)
) {$charset};";
    }

    public function down(): string
    {
        $table = $this->table('tenants');

        return "DROP TABLE IF EXISTS {$table}";
    }
}
