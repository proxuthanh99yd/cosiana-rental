<?php

declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_015_AddPriceTypeToRoomTypes extends Migration
{
    public function up(): string
    {
        $table = $this->table('room_types');

        return "ALTER TABLE {$table}
            ADD COLUMN price_type varchar(10) NOT NULL DEFAULT 'monthly' AFTER base_price";
    }

    public function down(): string
    {
        $table = $this->table('room_types');

        return "ALTER TABLE {$table}
            DROP COLUMN price_type";
    }
}
