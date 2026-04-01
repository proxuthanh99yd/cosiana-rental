<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_026_CreateRefunds extends Migration
{
    public function up(): string
    {
        $table = $this->table('refunds');
        $charset = 'utf8mb4';

        return "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            contract_id bigint(20) unsigned NOT NULL,
            payment_id bigint(20) unsigned DEFAULT NULL,
            amount int NOT NULL,
            method varchar(20) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            vnpay_request_id varchar(32) DEFAULT NULL,
            vnpay_response_code varchar(5) DEFAULT NULL,
            vnpay_transaction_no varchar(50) DEFAULT NULL,
            reason text DEFAULT NULL,
            processed_by bigint(20) unsigned DEFAULT NULL,
            processed_at datetime DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (id),
            INDEX idx_contract (contract_id),
            INDEX idx_payment (payment_id),
            INDEX idx_status (status)
        ) DEFAULT CHARSET={$charset}";
    }

    public function down(): string
    {
        $table = $this->table('refunds');

        return "DROP TABLE IF EXISTS {$table}";
    }
}
