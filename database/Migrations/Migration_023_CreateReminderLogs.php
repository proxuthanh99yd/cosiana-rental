<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_023_CreateReminderLogs extends Migration
{
    public function up(): string
    {
        $table = $this->table('reminder_logs');
        $charset = 'utf8mb4';

        return "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            invoice_id bigint(20) unsigned NOT NULL,
            days_before int(11) NOT NULL,
            sent_at datetime NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'sent',
            PRIMARY KEY (id),
            INDEX idx_invoice_days (invoice_id, days_before),
            INDEX idx_sent_at (sent_at)
        ) DEFAULT CHARSET={$charset}";
    }

    public function down(): string
    {
        $table = $this->table('reminder_logs');

        return "DROP TABLE IF EXISTS {$table}";
    }
}
