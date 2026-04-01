---
tags:
  - cosiana
  - architecture
  - services
  - domain
aliases:
  - Services
  - Service Layer
---

# Services Overview

> **Layer**: Service (3rd from top in [[Architecture Overview]])
> **Namespace**: `Cosiana\Services`
> **Path**: `includes/Services/`
> **Count**: 12 service classes

Services are the validation and CRUD heart of the domain. Each service owns one entity, enforces business rules, delegates persistence to its [[AbstractRepository]], and writes every mutation to [[AuditLogService]]. Services never open their own transactions — that responsibility lives one layer up in [[UseCases Overview|UseCases]].

---

## Dependency rules

```
UseCase → Service → Repository
Service  may call another Service (e.g. BookingService calls ContractService)
Service  MUST NOT call a UseCase
```

---

## 1. ContractService

**File**: `includes/Services/ContractService.php`

Manages the full lifecycle of a `Contract` entity, delegating overlap detection and sequence generation to `ContractRepository`.

### Constructor dependencies

| Dependency | Role |
|---|---|
| `ContractRepository` | Primary persistence |
| `UnitRepository` | Existence check |
| `TenantRepository` | Existence check |
| `AuditLogService` | Mutation audit |

### Key methods

| Method | Signature | Description |
|---|---|---|
| `findOrFail` | `(int $id): array` | Proxy to repo; throws `EntityNotFoundException` |
| `create` | `(array $data): int` | Full creation flow — validate → FK checks → overlap check → generate number → insert → audit |
| `update` | `(int $id, array $data): void` | Updates `rent_amount`, `deposit_amount`, `end_date`, `notes` only |
| `activate` | `(int $id): void` | Transitions `booking → active`; throws if not in booking status |
| `terminate` | `(int $id): void` | Transitions `booking\|active → terminated` |
| `delete` | `(int $id): void` | Soft-deletes; throws `CANNOT_DELETE_ACTIVE_CONTRACT` if status is active |
| `increaseRefundable` | `(int $id, int $amount): void` | Atomic SQL increment on `refundable_amount` |
| `decreaseRefundable` | `(int $id, int $amount): void` | Atomic SQL decrement on `refundable_amount` |

### Contract number generation

```
format : CSN-{YYYY}-{NNNN}
example: CSN-2026-0042

year    = current calendar year (date('Y'))
seq     = ContractRepository::getNextSequence($year)
          → SELECT MAX(seq) + 1 for that year, resets each Jan 1
sprintf : sprintf('CSN-%04d-%04d', $year, $seq)
```

### `create()` validation rules

| Field | Rules |
|---|---|
| `unit_id` | Required, Numeric ≥ 1 |
| `tenant_id` | Required, Numeric ≥ 1 |
| `start_date` | Required |
| `end_date` | Required, DateRange (must be after `start_date`) |
| `rent_amount` | Required, Numeric ≥ 1 |
| `deposit_amount` | Required, Numeric ≥ 0 |

Post-validation checks (throw `BusinessException`):
- Unit must exist → `InvalidArgumentException`
- Tenant must exist → `InvalidArgumentException`
- No overlapping contract on unit for date range → `OVERLAPPING_CONTRACT`

### `update()` validation rules

Editable fields only. `start_date` is injected from the stored record for `DateRangeRule` context.

| Field | Rules |
|---|---|
| `rent_amount` | Required, Numeric ≥ 1 |
| `deposit_amount` | Required, Numeric ≥ 0 |
| `end_date` | Required, DateRange |

### Audit actions

`created` · `activated` · `terminated` · `deleted` · `updated` · `overpayment_to_credit`

---

## 2. InvoiceService

**File**: `includes/Services/InvoiceService.php`

Handles creation, update, bulk status changes, and deletion of `Invoice` records.

### Constructor dependencies

| Dependency | Role |
|---|---|
| `InvoiceRepository` | Primary persistence |
| `ContractRepository` | Status gate check |
| `AuditLogService` | Mutation audit |

### Key methods

| Method | Signature | Description |
|---|---|---|
| `create` | `(array $data): int` | Validate → contract status gate → generate invoice number → insert → audit |
| `createDepositInvoice` | `(int $contractId, int $amount): int` | Convenience factory: type=deposit, period=today, due=today |
| `update` | `(int $id, array $data): void` | Updates `total_amount`, `due_date`, `period_start`, `period_end` |
| `markOverdue` | `(): int` | Fetches all overdue invoices, updates status, returns count |
| `voidPendingByContract` | `(int $contractId): int` | Sets all `pending`/`partial` invoices for a contract to `voided`; no own tx |
| `delete` | `(int $id): void` | Hard-deletes; throws `LogicException` if `paid_amount > 0` |

### Invoice number generation

```
format : INV-{YYYYMM}-{NNNN}
example: INV-202603-0007

yearMonth = date('Ym')          // e.g. 202603
seq       = InvoiceRepository::getNextSequence($yearMonth)
sprintf   : sprintf('INV-%s-%04d', $yearMonth, $seq)
```

### Contract status gate

The `type` field controls which contract statuses are valid at insertion:

| Invoice type | Required contract status |
|---|---|
| `deposit` | `booking` |
| `rent` / `adjustment` (anything else) | `active` |

Violation throws `ValidationException` with field `contract_id`.

### `create()` validation rules

| Field | Rules |
|---|---|
| `contract_id` | Required, Numeric ≥ 1 |
| `type` | Optional (defaults to `rent`) |
| `period_start` | Required |
| `period_end` | Required |
| `total_amount` | Required, Numeric ≥ 1 |
| `due_date` | Required |

### Insert defaults

`paid_amount = 0`, `deposit_applied_amount = 0`, `status = pending`

### Audit actions

`created` · `updated` · `voided` (reason: `contract_terminated`) · `deleted`

---

## 3. PaymentService

**File**: `includes/Services/PaymentService.php`

Manages `Payment` records including idempotent creation, atomic verification, rejection, and guarded deletion.

### Constructor dependencies

| Dependency | Role |
|---|---|
| `PaymentRepository` | Primary persistence |
| `InvoiceRepository` | paid_amount update |
| `LedgerService` | Credit entry on verify |
| `AuditLogService` | Mutation audit |

### Key methods

| Method | Signature | Description |
|---|---|---|
| `create` | `(array $data): int` | Validate → idempotency check → invoice existence check → insert → audit |
| `verify` | `(int $id): void` | Lock row (FOR UPDATE) → status check → stamp `verified` → recalculate `paid_amount` → update invoice status → ledger credit |
| `reject` | `(int $id): void` | Status check → stamp `rejected` → audit |
| `update` | `(int $id, array $data): void` | Only `pending` payments; validates same fields as create |
| `delete` | `(int $id): void` | Only `pending` payments; hard-deletes |
| `findOrFail` | `(int $id): array` | Proxy to repo |

### `create()` validation rules

| Field | Rules |
|---|---|
| `invoice_id` | Required, Numeric ≥ 1 |
| `amount` | Required, Numeric ≥ 1 |
| `method` | Required, InArray: `cash`, `bank_transfer` |
| `transaction_ref` | Optional |
| `idempotency_key` | Optional |

### Idempotency

If `idempotency_key` is supplied and a payment with that key already exists, `create()` returns the **existing ID** immediately — no second insert. This prevents duplicate payment creation in retried requests.

### `verify()` internals

Calls `PaymentRepository::findForVerification($id)` which issues `SELECT … FOR UPDATE` — acquires a row-level lock for the duration of the caller's transaction. Then:

1. Guard: `status !== 'pending'` → throws `PAYMENT_NOT_PENDING`
2. `UPDATE payments SET status='verified', verified_at=now(), verified_by=user_id`
3. `sumVerifiedByInvoiceId($invoiceId)` — SUM of all verified payments on that invoice
4. Invoice `new_status = (paid_amount + deposit_applied_amount) >= total_amount ? 'paid' : 'partial'`
5. `InvoiceRepository::updatePaidAmount($invoiceId, $newPaidAmount, $newInvoiceStatus)`
6. `LedgerService::appendEntry('invoice', $invoiceId, 'credit', $amount, 'Payment verified #N')`

### Guard rules

| Operation | Guard |
|---|---|
| `verify` | status must be `pending` → `PAYMENT_NOT_PENDING` |
| `reject` | status must be `pending` → `PAYMENT_NOT_PENDING` |
| `update` | status must be `pending` → `LogicException` |
| `delete` | status must be `pending` → `LogicException` |

### Audit actions

`created` · `verified` · `rejected` · `updated` · `deleted`

---

## 4. BookingService

**File**: `includes/Services/BookingService.php`

Orchestrates new booking creation and rent-invoice generation. Called by [[UseCases Overview#BookingManager|BookingManager]] and [[UseCases Overview#PaymentVerifierManager|PaymentVerifierManager]].

### Constructor dependencies

| Dependency | Role |
|---|---|
| `ContractService` | Creates the contract |
| `InvoiceService` | Creates the deposit invoice |
| `ContractRepository` | Overlap check |
| `AuditLogService` | Audit |

### Key methods

| Method | Signature | Description |
|---|---|---|
| `createBooking` | `(array $data): array{contract_id, deposit_invoice_id}` | Validate → overlap check → create contract (status=booking) → create deposit invoice |
| `generateRentInvoices` | `(int $contractId, string $start, string $end, int $monthlyRent, int $paymentMonths): array` | Generates all rent invoices for the full lease period; called post-deposit |

### `createBooking()` validation rules

| Field | Rules |
|---|---|
| `unit_id` | Required, Numeric ≥ 1 |
| `tenant_id` | Required, Numeric ≥ 1 |
| `start_date` | Required |
| `end_date` | Required |
| `rent_amount` | Required, Numeric ≥ 1 |
| `deposit_amount` | Required, Numeric ≥ 0 |
| `payment_months` | Required, Numeric ≥ 1 |

Post-validation: `ContractRepository::hasOverlappingContract()` check → throws `InvalidArgumentException`.

> **Important**: Rent invoices are **NOT** created here. They are deferred to `generateRentInvoices()`, which is called by `PaymentVerifierManager` after the deposit invoice is fully paid.

### `generateRentInvoices()` algorithm

1. Splits the date range into calendar-month slices using `DateTimeImmutable`.
2. Partial months at the start or end become **separate pro-rata invoices**:
   `amount = round(monthlyRent / daysInMonth * days)`
3. Full calendar months are grouped by `$paymentMonths` into a single invoice:
   `amount = monthlyRent * monthCount`
4. Each invoice is created via `InvoiceService::create()` with `type=rent`.
5. Returns `array<int, array{id: int, total_amount: int}>` for use by the deposit deduction algorithm.

### Audit actions

`booking_created` (on contract entity)

---

## 5. TransferService

**File**: `includes/Services/TransferService.php`

Handles unit-change (transfer / upgrade / downgrade) for active contracts. Immutable records — `delete()` always throws.

### Constructor dependencies

| Dependency | Role |
|---|---|
| `TransferRepository` | Insert transfer record |
| `ContractRepository` | Validate contract + update unit/rent |
| `UnitRepository` | Validate destination unit |
| `LedgerService` | Price-diff ledger entry |
| `InvoiceService` | Adjustment invoice |
| `AuditLogService` | Audit |

### Key methods

| Method | Signature | Description |
|---|---|---|
| `create` | `(array $data): int` | Full transfer flow (see below) |
| `delete` | `(int $id): void` | Always throws `LogicException` — transfers are immutable |

### `create()` validation rules

| Field | Rules |
|---|---|
| `contract_id` | Required, Numeric ≥ 1 |
| `from_unit_id` | Required, Numeric ≥ 1 |
| `to_unit_id` | Required, Numeric ≥ 1 |
| `new_rent` | Required, Numeric ≥ 1 |
| `effective_date` | Required |

### Business rule guards

| Guard | Error code |
|---|---|
| `effective_date` must not be in the past | `BACKDATE_NOT_ALLOWED` |
| Contract must be `active` | `CONTRACT_NOT_ACTIVE` |
| `from_unit_id` must match `contract.unit_id` | `FROM_UNIT_MISMATCH` |
| `from_unit_id !== to_unit_id` | `SAME_UNIT` |
| Destination unit must not have an active contract | `TO_UNIT_HAS_ACTIVE_CONTRACT` |

### Transfer execution flow

```
1. Validate input
2. Guard: effective_date >= today
3. Guard: contract.status === 'active'
4. Guard: contract.unit_id === from_unit_id
5. Guard: from_unit_id !== to_unit_id
6. Guard: to_unit exists + no active contract
7. INSERT transfer (contract_id, from, to, old_rent, new_rent, price_diff, effective_date)
8. UPDATE contract SET unit_id=to_unit_id, rent_amount=new_rent
9. IF price_diff !== 0:
     a. CREATE adjustment invoice (prorated: price_diff × remaining_days / 30)
        period: effective_date → min(end_of_month, contract.end_date)
     b. APPEND ledger entry (debit if rent increase, credit if decrease)
10. Audit log
```

### Audit actions

`unit_changed` (on transfer entity)

---

## 6. LedgerService

**File**: `includes/Services/LedgerService.php`

Append-only double-entry ledger. No updates or deletes — every financial event adds a new row.

### Constructor dependencies

| Dependency | Role |
|---|---|
| `LedgerRepository` | Append + balance queries |
| `AuditLogService` | Audit each entry |

### Key methods

| Method | Signature | Description |
|---|---|---|
| `appendEntry` | `(string $entityType, int $entityId, string $entryType, int $amount, ?string $description): int` | Insert ledger row; throws if `entryType` not `debit`/`credit` or `amount <= 0` |
| `getBalance` | `(string $entityType, int $entityId): int` | `SUM(credit) − SUM(debit)` for the entity |
| `findByEntity` | `(string $entityType, int $entityId): array` | All entries for an entity |

### Append-only guarantee

`LedgerRepository` has no `update()` or `delete()` surface exposed by `LedgerService`. Corrections are made by posting a counter-entry.

### Audit actions

`ledger_entry_created` (on ledger entity)

---

## 7. TenantService

**File**: `includes/Services/TenantService.php`

CRUD for `Tenant` with at-rest encryption of the national ID number field.

### Constructor dependencies

| Dependency | Role |
|---|---|
| `TenantRepository` | Primary persistence |
| `AuditLogService` | Audit (PII-safe) |

### Key methods

| Method | Signature | Description |
|---|---|---|
| `find` | `(int $id): ?array` | Find + auto-decrypt `id_number` |
| `findOrFail` | `(int $id): array` | Find + decrypt; throws `EntityNotFoundException` |
| `create` | `(array $data): int` | Validate → encrypt `id_number` → insert → PII-safe audit |
| `update` | `(int $id, array $data): void` | Validate → encrypt → update → PII-safe audit |
| `delete` | `(int $id): void` | Soft-delete → PII-safe audit |

### Validation rules

| Field | Rules |
|---|---|
| `name` | Required |
| `email` | EmailRule (optional; validated only when present) |
| `phone` | Optional |
| `id_number` | Optional |

### ID number encryption

```
algorithm : AES-256-CBC
key       : substr(hash('sha256', wp_salt('auth')), 0, 32)
iv        : openssl_random_pseudo_bytes(16)   // new IV per encrypt call
storage   : base64_encode($iv . '::' . $encrypted)
decrypt   : split on '::', base64_decode, openssl_decrypt
```

> The key is derived from the WordPress auth salt — changing `wp_salt('auth')` will permanently lose the ability to decrypt existing `id_number` values.

### PII handling in audit

Audit logs record only `name`, `phone`, `email` — **never** `id_number` — to prevent PII leakage in the audit trail.

### Audit actions

`created` · `updated` · `deleted`

---

## 8. PropertyService

**File**: `includes/Services/PropertyService.php`

Standard CRUD for `Property` with validation and audit.

### Validation rules

| Field | Rules |
|---|---|
| `name` | Required |
| `address` | Optional |

### Key methods

`create(array $data): int` · `update(int $id, array $data): void` · `delete(int $id): void`

### Audit actions

`created` · `updated` · `deleted`

---

## 9. RoomTypeService

**File**: `includes/Services/RoomTypeService.php`

CRUD for `RoomType` with FK check on `property_id` and `price_type` enumeration validation.

### Constructor dependencies

`RoomTypeRepository` · `PropertyRepository` (FK check) · `AuditLogService`

### Validation rules

| Field | Rules |
|---|---|
| `name` | Required |
| `property_id` | Required |
| `base_price` | Required, Numeric ≥ 1 |
| `price_type` | Required, InArray: `monthly`, `daily` |

Post-validation: `PropertyRepository::exists($propertyId)` → throws `InvalidArgumentException`.

### Key methods

`create(array $data): int` · `update(int $id, array $data): void` · `delete(int $id): void`

> **TODO in source**: delete should check that no units reference this room type before proceeding.

### Audit actions

`created` · `updated` · `deleted`

---

## 10. UnitService

**File**: `includes/Services/UnitService.php`

CRUD for `Unit` with FK check on `room_type_id`.

### Constructor dependencies

`UnitRepository` · `RoomTypeRepository` (FK check) · `AuditLogService`

### Validation rules

| Field | Rules |
|---|---|
| `code` | Required |
| `room_type_id` | Required, Numeric ≥ 1 |

Post-validation: `RoomTypeRepository::exists($roomTypeId)` → throws `InvalidArgumentException`.

### Key methods

`create(array $data): int` · `update(int $id, array $data): void` · `delete(int $id): void`

> **TODO in source**: delete should check for active contracts on the unit.

### Audit actions

`created` · `updated` · `deleted`

---

## 11. ReservationService

**File**: `includes/Services/ReservationService.php`

CRUD plus explicit status transition methods for `Reservation`.

### Constructor dependencies

`ReservationRepository` · `UnitRepository` · `TenantRepository` · `AuditLogService`

### Key methods

| Method | Description |
|---|---|
| `create(array $data): int` | Validate → unit/tenant existence → set status=`pending`, `holding_expires_at`=+48h → insert |
| `update(int $id, array $data): void` | Re-validate → unit/tenant existence → update |
| `confirm(int $id): void` | Guard: status must be `pending` → set `confirmed` |
| `cancel(int $id): void` | Guard: not already `cancelled` or `expired` → set `cancelled` |
| `delete(int $id): void` | Soft-delete |

### Validation rules

| Field | Rules |
|---|---|
| `unit_id` | Required, Numeric ≥ 1 |
| `tenant_id` | Required, Numeric ≥ 1 |
| `start_date` | Required |
| `end_date` | Required |
| `deposit_amount` | Required, Numeric ≥ 0 |

### Status transitions

```
pending ──confirm()──► confirmed
pending ──cancel()───► cancelled
pending ──[cron]─────► expired
confirmed ──cancel()─► cancelled
```

`holding_expires_at` is set to **+48 hours** at creation and used by the cron job to expire stale reservations.

### Audit actions

`created` · `updated` · `confirmed` · `cancelled` · `deleted`

---

## 12. AuditLogService

**File**: `includes/Services/AuditLogService.php`

Central mutation logger. Every service method that changes state calls `$this->audit->log()`. Records are append-only.

### Constructor dependencies

| Dependency | Role |
|---|---|
| `AuditLogRepository` | DB insert |
| `Logger` | PHP error-log / WP debug.log line |

### Key methods

| Method | Signature | Description |
|---|---|---|
| `log` | `(string $action, string $entityType, int $entityId, ?array $before, ?array $after): void` | Insert row + Logger::info |
| `findByEntity` | `(string $entity, int $entityId): array` | Query all log entries for one record |

### Row structure

| Column | Value |
|---|---|
| `action` | e.g. `created`, `activated`, `verified` |
| `entity` | e.g. `contract`, `payment`, `invoice` |
| `entity_id` | Primary key of the affected row |
| `before_data` | `wp_json_encode($before)` or `NULL` |
| `after_data` | `wp_json_encode($after)` or `NULL` |
| `user_id` | `get_current_user_id()` or `NULL` |
| `created_at` | `wp_date('Y-m-d H:i:s')` |

### Logger output

```
AUDIT: user={userId} action={action} entity={entityType}:{entityId}
```

Written via `Logger::info()` which appends to the WP debug log when `WP_DEBUG_LOG` is enabled.

---

## Cross-reference

- [[UseCases Overview]] — how services are composed inside transactions
- [[Validation Rules]] — full rule reference
- [[AbstractRepository]] — base persistence layer
- [[Architecture Overview]] — full layer diagram
