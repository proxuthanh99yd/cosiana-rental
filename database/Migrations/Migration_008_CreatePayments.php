<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_008_CreatePayments extends Migration
{
    public function up(): string
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = $this->table('payments');

        return "CREATE TABLE {$table} (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    invoice_id bigint(20) unsigned NOT NULL,
    amount int NOT NULL,
    method varchar(20) NOT NULL,
    transaction_ref varchar(100) NULL,
    idempotency_key varchar(64) NULL,
    status varchar(20) NOT NULL DEFAULT 'pending',
    paid_at datetime NULL,
    verified_at datetime NULL,
    verified_by bigint(20) unsigned NULL,
    created_at datetime NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uk_transaction_ref (transaction_ref),
      UNIQUE KEY uk_idempotency (idempotency_key),
      KEY idx_invoice (invoice_id),
      KEY idx_status (status)
) {$charset};";
    }

    public function down(): string
    {
        $table = $this->table('payments');

        return "DROP TABLE IF EXISTS {$table}";
    }
}
