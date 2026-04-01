---
tags:
  - domain
  - events
  - architecture
aliases:
  - Domain Events
  - Events
---

# Domain Events

All event DTOs live in `includes/Events/`.
The dispatcher infrastructure lives in `includes/Core/Events/`.

Events are **plain PHP objects** with `readonly` properties — no methods,
no logic. They carry exactly the data a listener needs; nothing more.

---

## Architecture

```mermaid
graph TD
    UC[UseCase]
    ED[EventDispatcherInterface]
    SED[SyncEventDispatcher]
    TX[TransactionManager]
    WP[WordPress do_action / add_action]

    UC -->|dispatchAfterCommit| ED
    ED -->|impl| SED
    SED -->|depth > 0 → queue| TX
    SED -->|depth = 0 → immediate| WP
    TX  -->|outermost commit| SED
    SED -->|do_action| WP
```

### EventDispatcherInterface

**File:** `includes/Core/Events/EventDispatcherInterface.php`

```php
interface EventDispatcherInterface {
    public function dispatch(object $event): void;
    public function listen(string $eventClass, callable $listener, int $priority = 10): void;
    public function dispatchAfterCommit(object $event): void;
}
```

### SyncEventDispatcher

**File:** `includes/Core/Events/SyncEventDispatcher.php`

The only production implementation. Bridges domain events to native WordPress
hooks — no additional queue infrastructure required.

#### Hook naming

Short class name converted from `CamelCase` to `snake_case`, prefixed with
`cosiana_rental_`:

```
ContractCreated      →  cosiana_rental_contract_created
ContractActivated    →  cosiana_rental_contract_activated
ContractTerminated   →  cosiana_rental_contract_terminated
ContractExpired      →  cosiana_rental_contract_expired
ContractUnitChanged  →  cosiana_rental_contract_unit_changed
PaymentVerified      →  cosiana_rental_payment_verified
InvoiceOverdue       →  cosiana_rental_invoice_overdue
```

#### Dispatch modes

| Method | Behaviour | When to use |
|---|---|---|
| `dispatch(event)` | Calls `do_action($hook, $event)` immediately | Side-effects that do not depend on DB commit |
| `dispatchAfterCommit(event)` | If inside a transaction (`depth > 0`): queues via `TransactionManager::afterCommit()`; fires only when the **outermost** `COMMIT` succeeds. If no transaction is active: dispatches immediately. | All use-case events — guarantees listeners see consistent DB state |

#### Listening to events

```php
// In a ServiceProvider::boot() or plugin code:
$dispatcher->listen(
    ContractActivated::class,
    function (ContractActivated $event): void {
        // send welcome email, provision access, etc.
    },
    priority: 10,
);

// Or directly via WP hooks:
add_action('cosiana_rental_contract_activated', function (ContractActivated $e): void {
    // ...
}, 10, 1);
```

---

## Event Reference

### ContractCreated

**File:** `includes/Events/ContractCreated.php`
**Hook:** `cosiana_rental_contract_created`
**Dispatched:** after a new contract or booking is persisted

```php
class ContractCreated {
    public function __construct(
        public readonly int    $contractId,
        public readonly string $contractNo,  // e.g. "CSN-2025-0042"
        public readonly int    $tenantId,
        public readonly int    $unitId,
    ) {}
}
```

**Typical listeners:** send booking confirmation email, create audit log entry,
update unit availability cache.

---

### ContractActivated

**File:** `includes/Events/ContractActivated.php`
**Hook:** `cosiana_rental_contract_activated`
**Dispatched:** when the deposit invoice is fully paid and the contract
transitions `booking → active`

```php
class ContractActivated {
    public function __construct(
        public readonly int    $contractId,
        public readonly string $contractNo,
        public readonly int    $depositAmount,    // actual amount paid (VND integer)
        public readonly int    $depositInvoiceId,
        public readonly array  $rentInvoiceIds,   // int[]
    ) {}
}
```

**Typical listeners:** generate rent invoices for future periods, send move-in
confirmation, provision door access codes.

> `depositAmount` comes from the invoice record — it is the **actual deposit
> collected**, which may differ from `Contract::depositAmount` if a manual
> adjustment was applied.

---

### ContractTerminated

**File:** `includes/Events/ContractTerminated.php`
**Hook:** `cosiana_rental_contract_terminated`
**Dispatched:** when a contract is manually terminated by staff

```php
class ContractTerminated {
    public function __construct(
        public readonly int $contractId,
        public readonly int $unitId,
    ) {}
}
```

**Typical listeners:** mark unit as available, cancel outstanding invoices,
send termination notice to tenant.

---

### ContractExpired

**File:** `includes/Events/ContractExpired.php`
**Hook:** `cosiana_rental_contract_expired`
**Dispatched:** by the `ExpireContractsJob` cron job when a contract's
`end_date` passes and the contract is still `active`

```php
class ContractExpired {
    public function __construct(
        public readonly int    $contractId,
        public readonly int    $unitId,
        public readonly string $endDate,   // Y-m-d format
    ) {}
}
```

**Typical listeners:** free the unit, archive ledger, notify tenant of
expiry, trigger deposit-refund workflow.

---

### ContractUnitChanged

**File:** `includes/Events/ContractUnitChanged.php`
**Hook:** `cosiana_rental_contract_unit_changed`
**Dispatched:** when a tenant is transferred from one unit to another
under an existing active contract

```php
class ContractUnitChanged {
    public function __construct(
        public readonly int $contractId,
        public readonly int $fromUnitId,
        public readonly int $toUnitId,
        public readonly int $priceDiff,  // new rent − old rent (VND; may be negative)
    ) {}
}
```

**Typical listeners:** update unit availability for both units, issue
adjustment invoice if `priceDiff !== 0`, send relocation notice to tenant.

---

### PaymentVerified

**File:** `includes/Events/PaymentVerified.php`
**Hook:** `cosiana_rental_payment_verified`
**Dispatched:** when a **non-deposit** payment is verified by staff
(deposit verification triggers `ContractActivated` instead)

```php
class PaymentVerified {
    public function __construct(
        public readonly int $paymentId,
        public readonly int $invoiceId,
        public readonly int $amount,      // VND integer
        public readonly int $verifiedBy,  // WP user ID
    ) {}
}
```

**Typical listeners:** update invoice `paid_amount`, append ledger credit
entry, send payment receipt to tenant.

---

### InvoiceOverdue

**File:** `includes/Events/InvoiceOverdue.php`
**Hook:** `cosiana_rental_invoice_overdue`
**Dispatched:** by the `MarkOverdueInvoicesJob` cron job when an unpaid
invoice passes its `due_date`

```php
class InvoiceOverdue {
    public function __construct(
        public readonly int $invoiceId,
        public readonly int $contractId,
    ) {}
}
```

**Typical listeners:** send overdue reminder to tenant, flag contract for
review, increment overdue counter in reporting dashboard.

---

## Summary Table

| Event | Hook suffix | Payload | Dispatch trigger |
|---|---|---|---|
| `ContractCreated` | `contract_created` | contractId, contractNo, tenantId, unitId | New contract / booking saved |
| `ContractActivated` | `contract_activated` | contractId, contractNo, depositAmount, depositInvoiceId, rentInvoiceIds | Deposit fully paid |
| `ContractTerminated` | `contract_terminated` | contractId, unitId | Manual termination |
| `ContractExpired` | `contract_expired` | contractId, unitId, endDate | Cron — end date passed |
| `ContractUnitChanged` | `contract_unit_changed` | contractId, fromUnitId, toUnitId, priceDiff | Unit transfer completed |
| `PaymentVerified` | `payment_verified` | paymentId, invoiceId, amount, verifiedBy | Staff verifies non-deposit payment |
| `InvoiceOverdue` | `invoice_overdue` | invoiceId, contractId | Cron — due date passed unpaid |

All events are dispatched via `dispatchAfterCommit()` from use cases — they
fire only after the wrapping `$wpdb` transaction has committed successfully.

---

## See also

- [[Entities]] — entity state machines that events announce
- [[Policies]] — guards that run before the state change triggering an event
- [[Entity Relationship Diagram]] — structural context for payload IDs
