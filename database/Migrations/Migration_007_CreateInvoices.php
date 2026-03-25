<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_007_CreateInvoices extends Migration
{
    public function up(): string
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = $this->table('invoices');

        return "CREATE TABLE {$table} (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    contract_id bigint(20) unsigned NOT NULL,
    invoice_no varchar(50) NOT NULL,
    period_start date NOT NULL,
    period_end date NOT NULL,
    total_amount int NOT NULL,
    paid_amount int NOT NULL DEFAULT 0,
    due_date date NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'pending',
    created_at datetime NOT NULL,
    updated_at datetime NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uk_invoice_no (invoice_no),
      KEY idx_contract (contract_id),
      KEY idx_status (status)
) {$charset};";
    }

    public function down(): string
    {
        $table = $this->table('invoices');

        return "DROP TABLE IF EXISTS {$table}";
    }
}
