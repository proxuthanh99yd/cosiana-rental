---
tags:
  - database
  - schema
  - tables
  - sql
aliases:
  - DB Schema
  - Table Reference
  - Database Tables
---

# Schema Reference

All tables carry the WordPress table prefix (`$wpdb->prefix`), making the effective names `wp_cosiana_*` in a default installation.

Migrations live in `database/Migrations/` and are named `Migration_NNN_Description`. The runner uses `cosiana_migrations` (a non-prefixed tracking table) and fires automatically when the plugin version changes.

## Related

- [[Security Model]] — Encryption details for `tenants.id_number`
- [[Booking to Active Contract]] — Which tables change during the booking flow
- [[Quick Pay Flow]] — `payments` + `invoices` + `ledger` writes
- [[Unit Transfer Flow]] — `transfers` + `contracts` + `invoices` writes
- [[Refund Flow]] — `contracts.refundable_amount` + `ledger` writes

---

## Table Overview

| Table | Purpose | Soft Delete |
|---|---|---|
| `contracts` | Core rental agreements | Yes |
| `invoices` | Billable line items per contract | Yes |
| `payments` | Payment records per invoice | Yes |
| `ledger` | Append-only financial journal | No — immutable |
| `audit_logs` | Immutable mutation log | No — immutable |
| `properties` | Physical buildings | Yes |
| `room_types` | Room categories within a property | Yes |
| `units` | Individual rentable rooms | Yes |
| `tenants` | Renter profiles | Yes |
| `reservations` | Pre-contract holds | Yes |
| `transfers` | Unit-to-unit transfer records | Soft (deleted_at) |
| `availability` | Denormalised unit/date status grid | No |

---

## `contracts`

Core entity. One row per rental agreement.

| Column | Type | Constraints | Notes |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | PK, AUTO_INCREMENT | |
| `reservation_id` | BIGINT | NULL | FK → `reservations.id`; NULL if booked directly |
| `unit_id` | BIGINT | NOT NULL | FK → `units.id` |
| `tenant_id` | BIGINT | NOT NULL | FK → `tenants.id` |
| `contract_no` | VARCHAR(50) | NOT NULL, UNIQUE | Format `CSN-YYYY-NNNN` via `ContractNo` value object |
| `start_date` | DATE | | |
| `end_date` | DATE | | |
| `rent_amount` | INT | | Monthly rent in VND (integer) |
| `deposit_amount` | INT | | Deposit collected in VND |
| `refundable_amount` | INT | DEFAULT 0 | Running balance of refundable deposit; decremented by refunds |
| `deposit_deducted` | TINYINT(1) | DEFAULT 0 | Flag: deposit applied to rent arrears |
| `notes` | TEXT | NULL | Free text |
| `deposit_method` | VARCHAR(20) | NULL | `cash` or `bank_transfer` |
| `deposit_transaction_ref` | VARCHAR(100) | NULL | Bank reference for deposit payment |
| `status` | VARCHAR(20) | DEFAULT `'active'` | Lifecycle: `booking → active → terminated / expired` |
| `holding_expires_at` | DATETIME | NULL | Deadline for converting a `booking` to `active` |
| `created_by` | BIGINT | NULL | `wp_users.ID` of the admin who created the record |
| `created_at` | DATETIME | | |
| `updated_at` | DATETIME | NULL | |
| `deleted_at` | DATETIME | NULL | Soft delete |

**Indexes:**

| Name | Columns |
|---|---|
| `idx_unit` | `unit_id` |
| `idx_tenant` | `tenant_id` |
| `idx_status_dates` | `(status, start_date, end_date)` |
| `uk_contract_no` | `contract_no` UNIQUE |

---

## `invoices`

One invoice per billing period or deposit collection.

| Column | Type | Constraints | Notes |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | PK, AUTO_INCREMENT | |
| `contract_id` | BIGINT | NOT NULL | FK → `contracts.id` |
| `invoice_no` | VARCHAR(50) | UNIQUE | Auto-generated sequence |
| `type` | VARCHAR(20) | DEFAULT `'rent'` | `deposit` / `rent` / `adjustment` |
| `period_start` | DATE | | Billing period start (NULL for deposit invoices) |
| `period_end` | DATE | | Billing period end (NULL for deposit invoices) |
| `total_amount` | INT | | Total due in VND |
| `paid_amount` | INT | DEFAULT 0 | Running total of verified payments |
| `deposit_applied_amount` | INT | DEFAULT 0 | Deposit credit applied to this invoice |
| `due_date` | DATE | | |
| `status` | VARCHAR(20) | DEFAULT `'pending'` | `pending / partial / paid / overdue` |
| `created_at` | DATETIME | | |
| `updated_at` | DATETIME | NULL | |
| `deleted_at` | DATETIME | NULL | Soft delete |

**Indexes:**

| Name | Columns |
|---|---|
| `idx_contract_type` | `(contract_id, type)` |

---

## `payments`

Individual payment records. Multiple payments can apply to one invoice (partial payments).

| Column | Type | Constraints | Notes |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | PK, AUTO_INCREMENT | |
| `invoice_id` | BIGINT | NOT NULL | FK → `invoices.id` |
| `amount` | INT | | VND |
| `method` | VARCHAR(20) | | `cash` / `bank_transfer` |
| `transaction_ref` | VARCHAR(100) | UNIQUE, NULL | Bank reference; NULL for cash |
| `idempotency_key` | VARCHAR(64) | UNIQUE, NULL | SHA-256 of `invoice_id + amount + ref`; prevents duplicate submission |
| `status` | VARCHAR(20) | DEFAULT `'pending'` | `pending / verified / rejected` |
| `paid_at` | DATETIME | NULL | When payment was recorded |
| `verified_at` | DATETIME | NULL | When an admin verified the payment |
| `verified_by` | BIGINT | NULL | `wp_users.ID` of verifier |
| `created_at` | DATETIME | | |
| `deleted_at` | DATETIME | NULL | Soft delete |

---

## `ledger`

**Append-only financial journal.** Rows are never updated or deleted.

| Column | Type | Constraints | Notes |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | PK, AUTO_INCREMENT | |
| `entity_type` | VARCHAR(20) | | e.g. `contract`, `payment`, `refund` |
| `entity_id` | BIGINT | | ID of the referenced entity |
| `entry_type` | VARCHAR(10) | | `debit` or `credit` |
| `amount` | INT | | VND |
| `description` | VARCHAR(255) | NULL | Human-readable memo |
| `created_at` | DATETIME | | |

**Indexes:**

| Name | Columns |
|---|---|
| `idx_entity` | `(entity_type, entity_id)` |

> **Invariant:** No `UPDATE` or `DELETE` (including soft-delete) is ever issued against this table. The repository layer enforces this.

---

## `audit_logs`

**Immutable mutation log.** Captures before/after state for every write operation.

| Column | Type | Constraints | Notes |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | PK, AUTO_INCREMENT | |
| `action` | VARCHAR(100) | | e.g. `contract.created`, `payment.verified` |
| `entity` | VARCHAR(100) | | Class name or table name |
| `entity_id` | BIGINT | | |
| `before_data` | LONGTEXT | NULL | JSON snapshot before mutation |
| `after_data` | LONGTEXT | NULL | JSON snapshot after mutation |
| `user_id` | BIGINT | NULL | `wp_users.ID`; NULL for system/cron actions |
| `created_at` | DATETIME | | |

**Indexes:**

| Name | Columns |
|---|---|
| `idx_entity` | `(entity, entity_id)` |

> **Invariant:** No `UPDATE` or `DELETE` is ever issued against this table.

---

## `properties`

Top-level physical building records.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT UNSIGNED PK | |
| `name` | VARCHAR(200) NOT NULL | |
| `address` | TEXT NULL | |
| `created_at` | DATETIME | |
| `updated_at` | DATETIME NULL | |
| `deleted_at` | DATETIME NULL | Soft delete |

---

## `room_types`

Room categories within a property. Base price defines the default rent for units of this type.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT UNSIGNED PK | |
| `property_id` | BIGINT NOT NULL | FK → `properties.id` |
| `name` | VARCHAR(200) NOT NULL | |
| `base_price` | INT | VND per billing period |
| `price_type` | VARCHAR(20) DEFAULT `'monthly'` | Billing cadence |
| `description` | TEXT NULL | |
| `created_at` | DATETIME | |
| `updated_at` | DATETIME NULL | |
| `deleted_at` | DATETIME NULL | Soft delete |

**Indexes:** `idx_property` on `property_id`.

---

## `units`

Individual rentable rooms. Uniquely identified by `code`.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT UNSIGNED PK | |
| `room_type_id` | BIGINT NOT NULL | FK → `room_types.id` |
| `code` | VARCHAR(50) UNIQUE NOT NULL | Human-readable room identifier, e.g. `A-101` |
| `description` | TEXT NULL | |
| `created_at` | DATETIME | |
| `updated_at` | DATETIME NULL | |
| `deleted_at` | DATETIME NULL | Soft delete |

**Indexes:** `idx_room_type` on `room_type_id`.

---

## `tenants`

Renter profiles. The national ID number is encrypted at rest.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT UNSIGNED PK | |
| `name` | VARCHAR(200) NOT NULL | |
| `phone` | VARCHAR(50) NULL | |
| `email` | VARCHAR(200) NULL | |
| `id_number` | VARBINARY(512) NULL | AES-256-CBC encrypted; see [[Security Model]] |
| `address` | TEXT NULL | |
| `created_at` | DATETIME | |
| `updated_at` | DATETIME NULL | |
| `deleted_at` | DATETIME NULL | Soft delete |

---

## `reservations`

Pre-contract unit holds. A reservation may or may not become a contract.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT UNSIGNED PK | |
| `unit_id` | BIGINT NOT NULL | FK → `units.id` |
| `tenant_id` | BIGINT NOT NULL | FK → `tenants.id` |
| `start_date` | DATE | |
| `end_date` | DATE | |
| `status` | VARCHAR(20) DEFAULT `'pending'` | `pending / holding / confirmed / cancelled` |
| `holding_expires_at` | DATETIME NULL | Auto-expire deadline |
| `notes` | TEXT NULL | |
| `created_at` | DATETIME | |
| `updated_at` | DATETIME NULL | |
| `deleted_at` | DATETIME NULL | Soft delete |

---

## `transfers`

Immutable log of unit-to-unit transfers within a contract.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT UNSIGNED PK | |
| `contract_id` | BIGINT NOT NULL | FK → `contracts.id` |
| `from_unit_id` | BIGINT NOT NULL | The unit being vacated |
| `to_unit_id` | BIGINT NOT NULL | The unit being moved into |
| `old_rent` | INT NULL | Rent on the old unit |
| `new_rent` | INT NULL | Rent on the new unit |
| `effective_date` | DATE NOT NULL | |
| `notes` | TEXT NULL | |
| `created_at` | DATETIME | |
| `deleted_at` | DATETIME NULL | Soft delete |

See [[Unit Transfer Flow]] for the full use-case logic.

---

## `availability`

Denormalised unit/date status grid. One row per unit per calendar date.

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT UNSIGNED PK | |
| `unit_id` | BIGINT NOT NULL | FK → `units.id` |
| `date` | DATE NOT NULL | |
| `status` | VARCHAR(20) NOT NULL | `available / booked / holding` |

**Constraints:** `UNIQUE(unit_id, date)` — prevents duplicate entries via `INSERT ... ON DUPLICATE KEY UPDATE`.

> Kept in sync by event listeners (e.g. `ContractActivated`, `ContractTerminated`) rather than by direct writes in use cases.
