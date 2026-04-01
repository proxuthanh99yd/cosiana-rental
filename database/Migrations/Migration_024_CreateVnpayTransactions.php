<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_024_CreateVnpayTransactions extends Migration
{
    public function up(): string
    {
        $table = $this->table('vnpay_transactions');
        $charset = 'utf8mb4';

        return "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            invoice_id bigint(20) unsigned NOT NULL,
            payment_id bigint(20) unsigned DEFAULT NULL,
            txn_ref varchar(100) NOT NULL,
            amount int(11) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            vnp_transaction_no varchar(50) DEFAULT NULL,
            vnp_bank_code varchar(20) DEFAULT NULL,
            vnp_response_code varchar(5) DEFAULT NULL,
            ip_address varchar(45) NOT NULL DEFAULT '',
            payment_url text DEFAULT NULL,
            expired_at datetime DEFAULT NULL,
            paid_at datetime DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uk_txn_ref (txn_ref),
            INDEX idx_invoice_status (invoice_id, status),
            INDEX idx_status_expired (status, expired_at)
        ) DEFAULT CHARSET={$charset}";
    }

    public function down(): string
    {
        $table = $this->table('vnpay_transactions');

        return "DROP TABLE IF EXISTS {$table}";
    }
}
