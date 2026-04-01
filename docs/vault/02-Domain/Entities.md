---
tags:
  - domain
  - entities
aliases:
  - Domain Entities
  - Entities
---

# Domain Entities

All entities live in `includes/Domain/Entities/`.
They are **plain PHP objects** — no ORM, no WordPress dependencies.
Repositories hydrate them from `array<string, mixed>` rows; entities never
talk to the database directly.

Money fields use the [[Value Objects#Money|Money]] value object (integer VND).
Date spans use [[Value Objects#DateRange|DateRange]].

---

## Contract

**File:** `includes/Domain/Entities/Contract.php`
**Namespace:** `Cosiana\Domain\Entities`

The central aggregate. Represents a signed or pending rental agreement between
a [[#Tenant]] and a [[#Unit]].

### Properties

| Property | Type | Notes |
|---|---|---|
| `id` | `?int` | `null` before first persist |
| `unitId` | `int` | FK → `wp_cosiana_units` |
| `tenantId` | `int` | FK → `wp_cosiana_tenants` |
| `reservationId` | `?int` | Optional origin reservation |
| `contractNo` | `ContractNo` | e.g. `CSN-2025-0042` |
| `leasePeriod` | `DateRange` | Inclusive start/end |
| `rentAmount` | `Money` | Monthly/daily rate |
| `depositAmount` | `Money` | May be `Money::zero()` |
| `status` | `string` | `booking \| active \| terminated \| expired` |
| `createdBy` | `?int` | WP user ID |
| `createdAt` | `?DateTimeImmutable` | |
| `updatedAt` | `?DateTimeImmutable` | Set on every transition |

### State Machine

```mermaid
stateDiagram-v2
    direction LR
    [*] --> booking : create()
    booking --> active      : activate()
    booking --> terminated  : terminate()
    active  --> terminated  : terminate()
    active  --> expired     : expire()  [cron]
    terminated --> [*]
    expired    --> [*]
```

| Transition | Method | Guard |
|---|---|---|
| `booking → active` | `activate()` | Status must be `booking`; throws `\LogicException` otherwise |
| `booking\|active → terminated` | `terminate()` | Status must be `booking` or `active` |
| `active → expired` | `expire()` | Status must be `active`; called by cron only |

Policy-level guards live in [[Policies#ContractPolicy|ContractPolicy]] and run
_before_ the entity method is called in the use-case layer.

### Methods

| Method | Returns | Notes |
|---|---|---|
| `activate()` | `void` | Transitions `booking → active` |
| `terminate()` | `void` | Transitions `booking\|active → terminated` |
| `expire()` | `void` | Transitions `active → expired` |
| `isActive()` | `bool` | `status === 'active'` |
| `isBooking()` | `bool` | `status === 'booking'` |
| `calculateTotalRent()` | `Money` | `rentAmount × leasePeriod.months()` (min 1) |

### Invariants (constructor)

- `unitId > 0` — throws `\InvalidArgumentException`
- `tenantId > 0` — throws `\InvalidArgumentException`
- `rentAmount` must not be zero — throws `\InvalidArgumentException`
- `status` must be one of the four allowed values — throws `\InvalidArgumentException`

---

## Invoice

**File:** `includes/Domain/Entities/Invoice.php`
**Namespace:** `Cosiana\Domain\Entities`

Represents a single billing document issued against a contract.
Three types exist: `deposit` (one per contract), `rent` (recurring), and
`adjustment` (ad-hoc corrections).

### Properties

| Property | Type | Notes |
|---|---|---|
| `id` | `?int` | |
| `contractId` | `int` | FK → `wp_cosiana_contracts` |
| `invoiceNo` | `string` | Human-readable number |
| `type` | `string` | `deposit \| rent \| adjustment` |
| `billingPeriod` | `DateRange` | Period the invoice covers |
| `totalAmount` | `Money` | Face value |
| `paidAmount` | `Money` | Running total of verified payments |
| `depositAppliedAmount` | `Money` | Deposit credit applied; default `Money::zero()` |
| `dueDate` | `DateTimeImmutable` | Overdue check threshold |
| `status` | `string` | `pending \| partial \| paid \| overdue` |
| `createdAt` | `?DateTimeImmutable` | |
| `updatedAt` | `?DateTimeImmutable` | |

### State Machine

```mermaid
stateDiagram-v2
    direction LR
    [*] --> pending : create()
    pending  --> partial  : recordPayment() [partial]
    pending  --> paid     : recordPayment() [full]
    pending  --> overdue  : markOverdue()
    partial  --> paid     : recordPayment() [full]
    partial  --> overdue  : markOverdue()
    paid     --> [*]
    overdue  --> [*]
```

> **Note:** `overdue` is a terminal state for the cron path.
> A payment received after an invoice is marked overdue will still update
> `paidAmount` and flip status to `paid` via `recordPayment()`.

### Methods

| Method | Returns | Notes |
|---|---|---|
| `recordPayment(Money $payment)` | `void` | Adds to `paidAmount`; sets `partial` or `paid` |
| `getBalanceDue()` | `Money` | `totalAmount − paidAmount` |
| `isOverdue()` | `bool` | Status is not `paid` AND `now > dueDate` |
| `markOverdue()` | `void` | Sets status to `overdue`; throws if already `paid` |
| `isDeposit()` | `bool` | `type === 'deposit'` |
| `isFullyPaid()` | `bool` | `paidAmount >= totalAmount` |

### Invariants (constructor)

- `contractId > 0`
- `type` ∈ `{deposit, rent, adjustment}`
- `totalAmount` must not be zero
- `status` ∈ `{pending, partial, paid, overdue}`

---

## Payment

**File:** `includes/Domain/Entities/Payment.php`
**Namespace:** `Cosiana\Domain\Entities`

Records a single payment attempt against an invoice. Uses the
[[Value Objects#PaymentStatus|PaymentStatus]] enum for its state machine.
Idempotency is enforced via `idempotency_key` at the repository level.

### Properties

| Property | Type | Notes |
|---|---|---|
| `id` | `?int` | |
| `invoiceId` | `int` | FK → `wp_cosiana_invoices` |
| `amount` | `Money` | Must not be zero |
| `method` | `string` | `cash \| bank_transfer` |
| `transactionRef` | `?string` | Bank reference number |
| `idempotencyKey` | `?string` | Duplicate-submission guard |
| `status` | `PaymentStatus` | Enum: `Pending \| Verified \| Rejected` |
| `paidAt` | `?DateTimeImmutable` | When money was received |
| `verifiedAt` | `?DateTimeImmutable` | When a staff member verified |
| `verifiedBy` | `?int` | WP user ID of verifier |
| `createdAt` | `?DateTimeImmutable` | |

### State Machine

```mermaid
stateDiagram-v2
    direction LR
    [*]     --> Pending  : create()
    Pending --> Verified : verify(userId)
    Pending --> Rejected : reject(userId, reason)
    Verified --> [*]
    Rejected --> [*]
```

`Verified` and `Rejected` are terminal states — `PaymentStatus::canTransitionTo()`
returns `false` for any further transition.

### Methods

| Method | Returns | Notes |
|---|---|---|
| `verify(int $userId)` | `void` | `Pending → Verified`; throws `PaymentAlreadyVerifiedException` if already verified |
| `reject(int $userId, string $reason)` | `void` | `Pending → Rejected`; throws `\LogicException` if not pending |
| `isPending()` | `bool` | `status === PaymentStatus::Pending` |

### Invariants (constructor)

- `invoiceId > 0`
- `amount` must not be zero
- `method` ∈ `{cash, bank_transfer}`

---

## Property

**File:** `includes/Domain/Entities/Property.php`
**Namespace:** `Cosiana\Domain\Entities`

Top-level organisational unit — a physical building or complex.
`final` class, no state machine.

### Properties

| Property | Type | Notes |
|---|---|---|
| `id` | `?int` | |
| `name` | `string` | Trimmed; required |
| `address` | `?string` | Free-text address |
| `createdAt` | `?DateTimeImmutable` | |
| `updatedAt` | `?DateTimeImmutable` | |

### Invariants

- `name` must not be blank after trimming — throws `\InvalidArgumentException`

---

## RoomType

**File:** `includes/Domain/Entities/RoomType.php`
**Namespace:** `Cosiana\Domain\Entities`

A category of rooms within a property (e.g. "Studio 25m²", "1-BR Deluxe").
`final` class.

### Properties

| Property | Type | Notes |
|---|---|---|
| `id` | `?int` | |
| `propertyId` | `int` | FK → `wp_cosiana_properties` |
| `name` | `string` | Trimmed; required |
| `basePrice` | `Money` | Must be `> 0` |
| `priceType` | `string` | `monthly \| daily` |
| `createdAt` | `?DateTimeImmutable` | |
| `updatedAt` | `?DateTimeImmutable` | |

### Invariants

- `propertyId > 0`
- `name` must not be blank after trimming
- `basePrice` must not be zero — throws `\InvalidArgumentException`
- `priceType` ∈ `{monthly, daily}`

---

## Unit

**File:** `includes/Domain/Entities/Unit.php`
**Namespace:** `Cosiana\Domain\Entities`

An individual rentable room. The `code` must be unique across the system
(enforced by `UniqueRule` in the service layer). `final` class.

### Properties

| Property | Type | Notes |
|---|---|---|
| `id` | `?int` | |
| `roomTypeId` | `int` | FK → `wp_cosiana_room_types` |
| `code` | `string` | e.g. `A-101`; trimmed; unique |
| `createdAt` | `?DateTimeImmutable` | |
| `updatedAt` | `?DateTimeImmutable` | |

### Invariants

- `roomTypeId > 0`
- `code` must not be blank after trimming

---

## Tenant

**File:** `includes/Domain/Entities/Tenant.php`
**Namespace:** `Cosiana\Domain\Entities`

Represents a person who rents a unit. `final` class. Sensitive PII (`idNumber`)
is encrypted at rest via `TenantCrypto` before being stored, and decrypted when
hydrated from the database — the entity itself holds the plaintext value in
memory only.

### Properties

| Property | Type | Notes |
|---|---|---|
| `id` | `?int` | |
| `name` | `string` | Trimmed; required |
| `phone` | `?string` | E.164 recommended |
| `email` | `?string` | |
| `idNumber` | `?string` | CCCD / passport; encrypted at rest |
| `createdAt` | `?DateTimeImmutable` | |
| `updatedAt` | `?DateTimeImmutable` | |

### Methods

| Method | Returns | Notes |
|---|---|---|
| `getMaskedIdNumber()` | `?string` | Returns `****1234`; masks all but last 4 chars |

### Invariants

- `name` must not be blank after trimming

### Security note

`TenantCrypto` (`includes/Core/Helpers/TenantCrypto.php`) encrypts `id_number`
using `AUTH_KEY` from `wp-config.php` before every repository write, and
decrypts on read. Never log or display the raw `idNumber` value; use
`getMaskedIdNumber()` for display.

---

## Reservation

**File:** `includes/Domain/Entities/Reservation.php`
**Namespace:** `Cosiana\Domain\Entities`

A soft-hold on a unit for a prospective tenant. Expires automatically after
48 hours if not converted into a contract.

### Properties

| Property | Type | Notes |
|---|---|---|
| `id` | `?int` | |
| `unitId` | `int` | FK → `wp_cosiana_units` |
| `tenantId` | `int` | FK → `wp_cosiana_tenants` |
| `period` | `DateRange` | Requested tenancy span |
| `depositAmount` | `Money` | Expected deposit |
| `status` | `string` | `pending \| confirmed \| expired \| cancelled` |
| `holdingExpiresAt` | `?DateTimeImmutable` | Typically `createdAt + 48h` |
| `createdAt` | `?DateTimeImmutable` | |
| `updatedAt` | `?DateTimeImmutable` | |

### State Machine

```mermaid
stateDiagram-v2
    direction LR
    [*]     --> pending   : create()
    pending --> confirmed : confirm()
    pending --> expired   : expire()  [cron / 48h]
    pending --> cancelled : cancel()
    confirmed --> cancelled : cancel()
    confirmed --> [*]
    expired   --> [*]
    cancelled --> [*]
```

### Methods

| Method | Returns | Notes |
|---|---|---|
| `confirm()` | `void` | `pending → confirmed`; throws if not pending |
| `cancel()` | `void` | `pending\|confirmed → cancelled`; throws if expired |
| `expire()` | `void` | `pending → expired`; throws if not pending |
| `isPending()` | `bool` | |
| `isHoldingExpired()` | `bool` | `holdingExpiresAt !== null && now > holdingExpiresAt` |

### Invariants

- `unitId > 0`
- `tenantId > 0`
- `status` ∈ `{pending, confirmed, expired, cancelled}`

---

## Transfer

**File:** `includes/Domain/Entities/Transfer.php`
**Namespace:** `Cosiana\Domain\Entities`

An **immutable** audit record of a unit change under an existing contract.
No state machine — `final` class, no mutation methods.

### Properties

| Property | Type | Notes |
|---|---|---|
| `id` | `?int` | |
| `contractId` | `int` | FK → `wp_cosiana_contracts` |
| `fromUnitId` | `int` | Origin unit |
| `toUnitId` | `int` | Destination unit |
| `priceDiff` | `int` | New rent − old rent (VND integer; may be negative) |
| `effectiveDate` | `DateTimeImmutable` | Date change took effect |
| `createdAt` | `?DateTimeImmutable` | |

### Invariants

- `contractId > 0`
- `fromUnitId > 0`
- `toUnitId > 0`
- `fromUnitId !== toUnitId` — same-unit transfers throw `\InvalidArgumentException`

The destination unit must have no active contract; this is pre-checked by
[[Policies#UnitAvailabilityPolicy|UnitAvailabilityPolicy::assertAvailableForTransfer()]].

---

## LedgerEntry

**File:** `includes/Domain/Entities/LedgerEntry.php`
**Namespace:** `Cosiana\Domain\Entities`

Append-only double-entry ledger record. Provides a financial audit trail
independent of invoice/payment lifecycle. `final` class, no mutation methods.

### Properties

| Property | Type | Notes |
|---|---|---|
| `id` | `?int` | |
| `entityType` | `string` | e.g. `contract`, `invoice`, `payment` |
| `entityId` | `int` | ID of the referenced entity |
| `entryType` | `string` | `debit \| credit` |
| `amount` | `Money` | Must be `> 0` |
| `description` | `?string` | Human-readable note |
| `createdAt` | `?DateTimeImmutable` | |

### Invariants

- `entityType` must not be blank
- `entityId > 0`
- `entryType` ∈ `{debit, credit}`
- `amount` must not be zero

> **Design intent:** Records are never updated or deleted.
> Corrections are made by issuing a reversing entry followed by a new entry.

---

## See also

- [[Entity Relationship Diagram]] — visual map of all relationships
- [[Value Objects]] — `Money`, `DateRange`, `ContractNo`, `PaymentStatus`, `PeriodType`
- [[Policies]] — guard rails for state transitions and availability
- [[Events]] — domain events emitted after successful use-case execution
