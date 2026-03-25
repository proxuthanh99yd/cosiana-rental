<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_012_CreateAuditLogs extends Migration
{
    public function up(): string
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = $this->table('audit_logs');

        return "CREATE TABLE {$table} (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    action varchar(100) NOT NULL,
    entity varchar(100) NOT NULL,
    entity_id bigint(20) unsigned NOT NULL,
    before_data longtext NULL,
    after_data longtext NULL,
    user_id bigint(20) unsigned NULL,
    created_at datetime NOT NULL,
      PRIMARY KEY  (id),
      KEY idx_entity (entity,entity_id)
) {$charset};";
    }

    public function down(): string
    {
        $table = $this->table('audit_logs');

        return "DROP TABLE IF EXISTS {$table}";
    }
}
