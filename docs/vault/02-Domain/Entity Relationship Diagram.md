---
tags:
  - domain
  - erd
  - architecture
aliases:
  - ERD
  - Entity Relations
---

# Entity Relationship Diagram

Overview of every aggregate and association in the Cosiana Rental domain.
All tables are prefixed `wp_cosiana_*`. See [[Entities]] for per-entity property details
and [[Value Objects]] for embedded value-object semantics.

---

## ERD

```mermaid
erDiagram
    Property {
        int     id          PK
        string  name
        string  address
    }

    RoomType {
        int     id          PK
        int     property_id FK
        string  name
        int     base_price
        string  price_type
    }

    Unit {
        int     id          PK
        int     room_type_id FK
        string  code
    }

    Tenant {
        int     id          PK
        string  name
        string  phone
        string  email
        string  id_number
    }

    Contract {
        int     id           PK
        int     unit_id      FK
        int     tenant_id    FK
        int     reservation_id FK "nullable"
        string  contract_no
        date    start_date
        date    end_date
        int     rent_amount
        int     deposit_amount
        string  status
        int     created_by   FK "WP user"
    }

    Invoice {
        int     id          PK
        int     contract_id FK
        string  invoice_no
        string  type
        date    billing_start
        date    billing_end
        int     total_amount
        int     paid_amount
        int     deposit_applied_amount
        date    due_date
        string  status
    }

    Payment {
        int     id              PK
        int     invoice_id      FK
        int     amount
        string  method
        string  transaction_ref
        string  idempotency_key
        string  status
        datetime paid_at
        datetime verified_at
        int     verified_by     FK "WP user"
    }

    Transfer {
        int     id            PK
        int     contract_id   FK
        int     from_unit_id  FK
        int     to_unit_id    FK
        int     price_diff
        date    effective_date
    }

    LedgerEntry {
        int     id          PK
        string  entity_type
        int     entity_id
        string  entry_type
        int     amount
        string  description
        datetime created_at
    }

    Reservation {
        int     id                  PK
        int     unit_id             FK
        int     tenant_id           FK
        date    period_start
        date    period_end
        int     deposit_amount
        string  status
        datetime holding_expires_at
    }

    AuditLog {
        int     id          PK
        string  action
        string  entity
        int     entity_id
        json    before
        json    after
        int     user_id     FK "WP user"
        datetime created_at
    }

    Property    ||--o{ RoomType     : "has"
    RoomType    ||--o{ Unit         : "has"
    Unit        ||--o{ Contract     : "leased via"
    Unit        ||--o{ Reservation  : "reserved via"
    Contract    }o--|| Tenant       : "belongs to"
    Reservation }o--|| Tenant       : "belongs to"
    Contract    ||--o{ Invoice      : "generates"
    Invoice     ||--o{ Payment      : "receives"
    Contract    ||--o{ Transfer     : "records"
    Contract    ||--o{ LedgerEntry  : "tracked by"
```

---

## Relationship Descriptions

### Property → RoomType (1 → N)
A **Property** is the top-level physical building or complex.
Each **RoomType** belongs to exactly one property and defines a category of rooms
(e.g. "Studio", "1-BR Deluxe") together with a `base_price` and `price_type`
(`monthly` or `daily`).

### RoomType → Unit (1 → N)
A **Unit** is an individual rentable room. Every unit inherits its pricing tier
from its parent `RoomType`. The `code` column is unique within the system and
is used throughout the UI as a human-readable identifier (e.g. "A-101").

### Unit → Contract (1 → N)
A unit can have **at most one active contract** at any given time — enforced by
[[Policies#UnitAvailabilityPolicy|UnitAvailabilityPolicy]].
Historical (terminated / expired) contracts remain and are never hard-deleted
once active.

### Contract → Tenant (N → 1)
Many contracts can reference the same tenant over time (a tenant may re-rent).
The `tenant_id` FK is immutable after creation.

### Unit → Reservation (1 → N)
Units can be soft-held via **Reservations** before a formal contract is signed.
A reservation blocks the unit for 48 hours (`holding_expires_at`). The cron
job `ExpireReservationsJob` releases stale holds automatically.

### Reservation → Tenant (N → 1)
Same tenant may have multiple reservations over time.

### Contract → Invoice (1 → N)
Contracts generate one **deposit** invoice on activation, plus one **rent**
invoice per billing period. Adjustment invoices may be issued manually.

### Invoice → Payment (1 → N)
Partial payments are supported; the `paid_amount` field is the running total.
An invoice progresses `pending → partial → paid` as payments are verified.

### Contract → Transfer (1 → N)
A **Transfer** is an immutable audit record created each time a tenant moves
from one unit to another under the same contract. `from_unit_id ≠ to_unit_id`
is enforced at construction time.

### Contract → LedgerEntry (1 → N)
`LedgerEntry` rows are **append-only** double-entry records (`debit` / `credit`)
scoped to an entity type + entity ID. They provide a financial audit trail
independent of invoice/payment status.

### AuditLog (standalone)
`AuditLog` tracks every mutation across **all** entities via
`AuditLogService::log()`. It stores a before/after JSON snapshot, the WP
user ID, action name, and entity identifier. It has no FK relationships — it
references entities by `entity_type` + `entity_id` strings.

---

## See also

- [[Entities]] — full property lists and state machines
- [[Value Objects]] — `Money`, `DateRange`, `ContractNo`
- [[Policies]] — availability and lifecycle guard rails
- [[Events]] — domain events fired on state transitions
