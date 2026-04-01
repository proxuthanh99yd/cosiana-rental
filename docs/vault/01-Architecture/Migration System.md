---
tags:
  - architecture
  - database
  - migrations
  - schema
aliases:
  - Migrations
  - Migration System
  - Database Schema
  - Schema Runner
---

# Migration System

**Files:**
- `database/Migration.php` — abstract base class
- `database/Schema.php` — migration runner
- `database/Migrations/Migration_NNN_*.php` — 22 individual migrations

The migration system tracks and applies incremental schema changes, running automatically on plugin activation and on version changes at boot time.

---

## How It Works

```mermaid
flowchart TD
    A["Schema::run()"] --> B["Ensure cosiana_migrations table exists"]
    B --> C["Scan database/Migrations/ for all Migration_NNN_* classes"]
    C --> D["Load applied versions from cosiana_migrations"]
    D --> E{Pending\nmigrations?}
    E -->|No| F["Done — no-op"]
    E -->|Yes| G["Sort by NNN version ascending"]
    G --> H["For each pending migration:\nmigration->up()"]
    H --> I["INSERT into cosiana_migrations\n(version, class, applied_at)"]
    I --> E

    style A fill:#4a6fa5,color:#fff
    style F fill:#5a8a6a,color:#fff
```

---

## `Migration` Abstract Base Class

```php
abstract class Migration
{
    abstract public function up(): void;
    abstract public function down(): void;  // used for rollback tooling

    public function version(): int
    {
        // Extracts NNN from class name: Migration_007_CreateContracts → 7
        preg_match('/Migration_(\d+)_/', static::class, $m);
        return (int) ($m[1] ?? 0);
    }
}
```

`version()` uses the class name to derive ordering — no manual version property needed.

---

## `Schema` Runner

```php
class Schema
{
    public function run(): void  // applies all pending migrations
    public function rollback(int $steps = 1): void  // reverses last N migrations
    public function reset(): void   // rolls back ALL (dev/test only)
    public function status(): array // returns applied/pending lists
}
```

### Tracking Table

```sql
CREATE TABLE {prefix}cosiana_migrations (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    version    SMALLINT UNSIGNED NOT NULL,
    class_name VARCHAR(200)      NOT NULL,
    applied_at DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_version (version)
) ENGINE=InnoDB;
```

### CREATE vs ALTER strategy

| Operation | Method | Reason |
|---|---|---|
| `CREATE TABLE` | `dbDelta()` | Idempotent; WP handles column diffing |
| `ALTER TABLE` | `$wpdb->query()` raw | `dbDelta()` does not support ALTER |
| `DROP COLUMN` / `DROP INDEX` | `$wpdb->query()` raw | Same — dbDelta cannot remove things |
| `CREATE INDEX` (standalone) | `$wpdb->query()` raw | More control over index type |

---

## All 22 Migrations

| # | Class (suffix) | Operation | Key columns / notes |
|---|---|---|---|
| 001 | `CreateProperties` | CREATE | `id, name, address, status, deleted_at` |
| 002 | `CreateRoomTypes` | CREATE | `id, property_id, name, base_price, deleted_at` |
| 003 | `CreateUnits` | CREATE | `id, room_type_id, unit_code, floor, status, deleted_at` |
| 004 | `CreateTenants` | CREATE | `id, name, phone, email, id_number, deleted_at` |
| 005 | `CreateReservations` | CREATE | `id, unit_id, tenant_id, status, holding_expires_at, deleted_at` |
| 006 | `CreateContracts` | CREATE | `id, contract_no, unit_id, tenant_id, status, start_date, end_date, rent, deposit` |
| 007 | `CreateInvoices` | CREATE | `id, contract_id, period_start, period_end, amount, status, due_date` |
| 008 | `CreatePayments` | CREATE | `id, invoice_id, amount, method, status, verified_at` |
| 009 | `CreateLedger` | CREATE | `id, contract_id, direction, amount, description, created_at` |
| 010 | `CreateTransfers` | CREATE | `id, from_contract_id, to_contract_id, amount, transferred_at` |
| 011 | `CreateAvailability` | CREATE | `id, unit_id, blocked_from, blocked_to, reason` |
| 012 | `CreateAuditLogs` | CREATE | `id, action, entity, entity_id, before, after, user_id, created_at` |
| 013 | `AddSoftDeletes` | ALTER | Adds `deleted_at` to tables missing it |
| 014 | `AddRentColumnsToTransfers` | ALTER | Adds `rent_amount`, `deposit_amount` to `transfers` |
| 015 | `AddPriceTypeToRoomTypes` | ALTER | Adds `price_type` ENUM(`fixed`,`per_person`) |
| 016 | `DropUnitStatusColumn` | ALTER | Drops legacy `status` column from `units` |
| 017 | `AddDepositDeductedToContracts` | ALTER | Adds `deposit_deducted` TINYINT(1) |
| 018 | `AddBookingFieldsToContracts` | ALTER | Adds `reservation_id`, `booked_at` |
| 019 | `AddTypeAndDepositAppliedToInvoices` | ALTER | Adds `type` ENUM, `deposit_applied` TINYINT(1) |
| 020 | `AddHoldingExpiresToContracts` | ALTER | Adds `holding_expires_at` DATETIME |
| 021 | `AddRefundableToContracts` | ALTER | Adds `refundable_deposit` INT (VND integer) |
| 022 | `AddContractStatusDatesIndex` | ALTER | Adds composite index on `(status, end_date)` |

---

## Adding a New Migration

1. Create `database/Migrations/Migration_023_YourDescription.php`
2. Extend `Cosiana\Database\Migration`
3. Implement `up()` and `down()`
4. `Schema::run()` picks it up automatically on next plugin load

```php
<?php
declare(strict_types=1);

namespace Cosiana\Database\Migrations;

use Cosiana\Database\Migration;

class Migration_023_AddNotesFieldToTenants extends Migration
{
    public function up(): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'cosiana_tenants';
        $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `notes` TEXT NULL AFTER `email`");
    }

    public function down(): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'cosiana_tenants';
        $wpdb->query("ALTER TABLE `{$table}` DROP COLUMN `notes`");
    }
}
```

---

## When Does Schema::run() Execute?

| Trigger | Location |
|---|---|
| Plugin **activation** | `register_activation_hook` in `cosiana-rental.php` |
| Plugin **version change** (upgrade) | `plugins_loaded` hook, after providers boot — checked against `get_option('cosiana_rental_db_version')` |

See [[Plugin Lifecycle]] for full timing.

---

## Cross-Reference

- [[Plugin Lifecycle]] — activation and upgrade triggers
- [[Architecture Overview]] — where `database/` sits in the directory tree
- [[ServiceProvider]] — `DatabaseServiceProvider` handles the `\wpdb` binding that migrations use
