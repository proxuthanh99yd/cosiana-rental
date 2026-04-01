---
tags:
  - cosiana
  - architecture
  - usecases
  - domain
aliases:
  - UseCases
  - Use Case Layer
  - Application Layer
---

# UseCases Overview

> **Layer**: UseCase (2nd from top in [[Architecture Overview]])
> **Namespace**: `Cosiana\UseCases`
> **Path**: `includes/UseCases/`
> **Count**: 13 files (12 managers + 1 abstract base)

UseCases are the **transaction boundary** of the application. Each use case wraps service calls inside `$this->transactional()` and fires domain events after commit via `$this->events->dispatchAfterCommit()`. UseCases never directly touch `$wpdb` — that is the repository's job.

---

## Abstract base: `UseCase`

**File**: `includes/UseCases/UseCase.php`

All use case managers extend this class.

```php
abstract class UseCase
{
    public function __construct(
        protected readonly TransactionManager $tx,
        protected readonly AuditLogService    $audit,
    ) {}

    protected function transactional(callable $callback): mixed
    {
        return $this->tx->transaction($callback);
    }

    protected function auditWrite(
        string $action, string $entity, int $entityId,
        ?array $before = null, ?array $after = null,
    ): void {
        $this->audit->log($action, $entity, $entityId, $before, $after);
    }
}
```

| Helper | Purpose |
|---|---|
| `transactional(callable)` | Wraps callback in `START TRANSACTION / COMMIT / ROLLBACK` |
| `auditWrite(...)` | Convenience proxy to `AuditLogService::log()` |

Events dispatched via `EventDispatcherInterface::dispatchAfterCommit()` are **queued** during the transaction and fired only after a successful `COMMIT`, preventing events from escaping on rollback.

---

## 1. BookingManager

**File**: `includes/UseCases/BookingManager.php`

Entry point for the new-booking flow. Delegates to [[Services Overview#4. BookingService|BookingService]] and dispatches `ContractCreated`.

### Dependencies

`BookingService` · `ContractRepository` · `EventDispatcherInterface`

### `create(array $data): array{contract_id, deposit_invoice_id}`

```
TRANSACTION {
    BookingService::createBooking($data)
        → ContractService::create()         // contract status = booking
        → InvoiceService::createDepositInvoice()
    IF data['notes']: ContractRepository::update(notes)
    dispatchAfterCommit(ContractCreated)
}
RETURN { contract_id, deposit_invoice_id }
```

> Rent invoices are **not** created here. They are deferred to `PaymentVerifierManager` and generated when the deposit invoice is fully paid.

### Events dispatched

| Event | When |
|---|---|
| `ContractCreated(contractId, contractNo, tenantId, unitId)` | After commit |

---

## 2. PaymentVerifierManager *(most complex)*

**File**: `includes/UseCases/PaymentVerifierManager.php`

Handles all payment state transitions. Contains the deposit-activation flow that is the most complex sequence in the entire plugin.

### Dependencies

`PaymentService` · `PaymentPolicy` · `EventDispatcherInterface` · `InvoiceRepository` · `ContractService` · `BookingService` · `ContractPolicy`

### Public methods

| Method | Transaction | Description |
|---|---|---|
| `create(array $data): int` | Yes | Create payment record only (no verify) |
| `verify(int $id): void` | Yes | Standalone verify — wraps `verifyInternal` in its own tx |
| `verifyInternal(int $id): void` | No | Verify without opening a new tx; for composition inside existing tx |
| `reject(int $id): void` | No | `PaymentPolicy::assertCanReject()` → `PaymentService::reject()` |
| `update(int $id, array $data): void` | No | `PaymentPolicy::assertCanEdit()` → `PaymentService::update()` |
| `delete(int $id): void` | No | `PaymentPolicy::assertCanDelete()` → `PaymentService::delete()` |

### `verifyInternal()` flow

```
1. PaymentService::findOrFail($id)                    // load payment
2. InvoiceRepository::findForUpdate($invoiceId)       // lock invoice row (FOR UPDATE)
3. PaymentService::verify($id)
       → lock payment row (FOR UPDATE via findForVerification)
       → guard: status must be 'pending'
       → UPDATE status='verified', verified_at, verified_by
       → sumVerifiedByInvoiceId() → recalculate paid_amount
       → updatePaidAmount() + new invoice status (paid | partial)
       → LedgerService::appendEntry(credit)
4. Re-read invoice (paid_amount now updated)
5. IF overpayment > 0 AND type != 'deposit':
       ContractService::increaseRefundable(overpayment)
       auditWrite('overpayment_to_credit')
6. isFullyPaid = (paid_amount + deposit_applied_amount) >= total_amount
7. IF type == 'deposit' AND isFullyPaid:
       → handleDepositFullyPaid()         [see deposit activation flow]
       RETURN
8. ELSE:
       dispatchAfterCommit(PaymentVerified)
```

### Deposit activation flow (`handleDepositFullyPaid`)

Triggered when a deposit invoice reaches `paid` status. The full sequence activates the contract, generates all rent invoices, and applies the deposit as a credit across them.

```
CONTRACT ACTIVATION
─────────────────────────────────────────────────────────────────
contract = ContractService::findOrFail(contractId)
Guard: contract.status must be 'booking' (idempotency — skip if already active)
ContractPolicy::assertCanActivate(contract)
ContractService::activate(contractId)          // booking → active

RENT INVOICE GENERATION
─────────────────────────────────────────────────────────────────
paymentMonths = contract.payment_months
rentInvoices  = BookingService::generateRentInvoices(
    contractId, start_date, end_date, rent_amount, paymentMonths
)

DEPOSIT DEDUCTION ALGORITHM  (see full detail below)
─────────────────────────────────────────────────────────────────
[see §Deposit Deduction Algorithm]

REFUNDABLE CREDIT RE-APPLICATION
─────────────────────────────────────────────────────────────────
Re-read contract.refundable_amount (may have been set in deduction step)
FOR each rentInvoice (forward order):
    gap = total_amount - deposit_applied_amount
    IF gap > 0 AND remainingCredit > 0:
        apply = MIN(remainingCredit, gap)
        invoiceRepo.increaseDepositApplied(apply)
        IF apply >= gap: updateStatus('paid')
        remainingCredit -= apply
        totalCreditApplied += apply
IF totalCreditApplied > 0:
    ContractService::decreaseRefundable(totalCreditApplied)

EVENT
─────────────────────────────────────────────────────────────────
dispatchAfterCommit(ContractActivated(
    contractId, contractNo, depositAmount,
    depositInvoiceId, rentInvoiceIds[]
))
```

### Deposit Deduction Algorithm

Applied immediately after rent invoices are generated, in **reverse chronological order** (last invoice first). This ensures the earliest invoices remain due for payment, covering the tenant's first months of rent.

```
depositRemaining = depositInvoice.paid_amount   // actual cash received

FOR each rentInvoice ordered by due_date DESC (last → first):
    IF depositRemaining <= 0: BREAK

    apply            = MIN(depositRemaining, rentInvoice.total_amount)
    invoiceRepo.increaseDepositApplied(rentInvoice.id, apply)   // atomic +=

    IF apply >= rentInvoice.total_amount:
        invoiceRepo.updateStatus(rentInvoice.id, 'paid')
        // NOTE: paid_amount is NOT touched — deposit_applied_amount tracks this

    depositRemaining -= apply

IF depositRemaining > 0:
    // Excess deposit becomes refundable credit on the contract
    ContractService::increaseRefundable(contractId, depositRemaining)
```

> **`paid_amount` vs `deposit_applied_amount`**: `paid_amount` exclusively tracks real cash payments (via `PaymentService::verify`). `deposit_applied_amount` tracks the portion of the deposit applied as prepayment credit. The invoice is considered fully paid when `paid_amount + deposit_applied_amount >= total_amount`.

### Events dispatched

| Event | Condition |
|---|---|
| `PaymentVerified(paymentId, invoiceId, amount, userId)` | Deposit not fully paid, or non-deposit invoice |
| `ContractActivated(contractId, contractNo, depositAmount, depositInvoiceId, rentInvoiceIds[])` | Deposit invoice becomes fully paid |

---

## 3. QuickPayManager

**File**: `includes/UseCases/QuickPayManager.php`

Atomic create-and-verify in one transaction. Used by the Quick Pay form in the admin UI.

### Dependencies

`PaymentService` · `PaymentVerifierManager` · `InvoiceRepository`

### `handle(array $data): array{payment_id, invoice_status}`

```
TRANSACTION {
    1. InvoiceRepository::findForUpdate($invoiceId)   // lock
    2. Guard: status IN ['pending', 'partial']         // INVOICE_NOT_PAYABLE
    3. Guard: amount > 0                               // INVALID_AMOUNT
    4. Guard: amount <= remaining                      // AMOUNT_EXCEEDS_REMAINING
       remaining = total_amount - paid_amount - deposit_applied_amount
    5. PaymentService::create(...)                     // insert pending payment
    6. PaymentVerifierManager::verifyInternal(...)     // no nested tx
    7. auditWrite('quick_pay')
    8. Re-read invoice for updated status
}
RETURN { payment_id, invoice_status }
```

> Uses `verifyInternal()` — not `verify()` — to avoid a nested transaction.

---

## 4. ContractLifecycleManager

**File**: `includes/UseCases/ContractLifecycleManager.php`

The administration entry point for all direct contract CRUD and lifecycle operations. The booking creation path goes through [[#1. BookingManager|BookingManager]] instead.

### Dependencies

`ContractService` · `TransferService` · `InvoiceService` · `UnitRepository` · `ContractPolicy` · `UnitAvailabilityPolicy` · `EventDispatcherInterface`

### Methods

| Method | Transaction | Flow |
|---|---|---|
| `create(array $data): int` | Yes | `ContractService::create()` → auto-create deposit invoice if `deposit_amount > 0` → `ContractCreated` event |
| `update(int $id, array $data): void` | Yes | `ContractService::update()` |
| `changeUnit(int $contractId, array $data): int` | Yes | `ContractPolicy::assertCanTerminate()` → `TransferService::create()` → `ContractUnitChanged` event |
| `terminate(int $id): void` | Yes | `ContractPolicy::assertCanTerminate()` → `InvoiceService::voidPendingByContract()` → `ContractService::terminate()` → `ContractTerminated` event |
| `expire(int $id): void` | Yes | Same as terminate but dispatches `ContractExpired` event (cron-driven) |
| `delete(int $id): void` | No | `ContractPolicy::assertCanDelete()` → `ContractService::delete()` |

### Terminate / Expire side effects

Before setting status to `terminated`, all `pending` and `partial` invoices for the contract are set to `voided` via `InvoiceService::voidPendingByContract()`. The voided count is included in the audit payload.

### Events dispatched

| Event | Method |
|---|---|
| `ContractCreated` | `create()` |
| `ContractUnitChanged(contractId, oldUnitId, newUnitId, rentDiff)` | `changeUnit()` |
| `ContractTerminated(contractId, unitId)` | `terminate()` |
| `ContractExpired(contractId, unitId, endDate)` | `expire()` |

---

## 5. RefundManager

**File**: `includes/UseCases/RefundManager.php`

Processes manual cash-out refunds from a contract's accumulated `refundable_amount` credit.

### Dependencies

`ContractService` · `LedgerService`

### `handle(array $data): array{refunded, remaining}`

```
TRANSACTION {
    contract = ContractService::findOrFail(contractId)
    available = contract.refundable_amount

    Guard: amount > 0                    // INVALID_AMOUNT
    Guard: amount <= available           // INSUFFICIENT_CREDIT

    ContractService::decreaseRefundable(contractId, amount)  // atomic SQL

    LedgerService::appendEntry(
        'contract', contractId, 'debit', amount,
        'Refund to tenant via {method}'
    )

    auditWrite('refund', before={refundable_before}, after={refunded, method, refundable_after})
}
RETURN { refunded: amount, remaining: available - amount }
```

---

## 6. InvoiceGenerator

**File**: `includes/UseCases/InvoiceGenerator.php`

Thin orchestration wrapper for invoice operations plus the cron-triggered overdue marking.

### Dependencies

`InvoiceService` · `InvoiceRepository` · `EventDispatcherInterface`

### Methods

| Method | Description |
|---|---|
| `create(array $data): int` | `TRANSACTION { InvoiceService::create() → auditWrite }` |
| `update(int $id, array $data): void` | `TRANSACTION { InvoiceService::update() → auditWrite }` |
| `delete(int $id): void` | `InvoiceService::delete()` (no tx) |
| `markOverdue(): int` | Iterate `InvoiceRepository::findOverdue()`, update each to `overdue`, dispatch `InvoiceOverdue` per invoice |

### Events dispatched

| Event | Method |
|---|---|
| `InvoiceOverdue(invoiceId, contractId)` | `markOverdue()` — one per invoice |

---

## 7 – 12. Standard CRUD Managers

These managers wrap their respective services in thin UseCase shells, providing the transaction boundary and audit double-write. They follow an identical pattern.

### Pattern

```php
class XxxManager extends UseCase
{
    public function create(array $data): int  { /* transactional + auditWrite */ }
    public function update(int $id, array $data): void { /* transactional + auditWrite */ }
    public function delete(int $id): void  { /* service->delete() */ }
}
```

| Manager | File | Wraps | Notable |
|---|---|---|---|
| `PropertyManager` | `UseCases/PropertyManager.php` | `PropertyService` | No transaction on delete (service is fast) |
| `RoomTypeManager` | `UseCases/RoomTypeManager.php` | `RoomTypeService` | No transaction on delete |
| `UnitManager` | `UseCases/UnitManager.php` | `UnitService` | No transaction on delete |
| `TenantManager` | `UseCases/TenantManager.php` | `TenantService` | PII-safe audit (no `id_number` in payload) |
| `ReservationManager` | `UseCases/ReservationManager.php` | `ReservationService` | Exposes `confirm()` / `cancel()` passthroughs |
| `LedgerManager` | `UseCases/LedgerManager.php` | `LedgerService` | Exposes `appendEntry()` + `getBalance()` |

---

## Transaction patterns summary

| Pattern | Usage |
|---|---|
| `transactional(fn)` | Standard: any multi-step mutation |
| `verifyInternal()` | Composition without nested tx (QuickPayManager) |
| No transaction | Single-service deletes, read-only queries |

### Nesting rule

**MySQL does not support nested transactions.** `verifyInternal()` exists precisely to allow `QuickPayManager::handle()` to call the verify logic from inside its own transaction without calling `verify()`, which would open a second `START TRANSACTION` and silently commit the outer one.

---

## Event dispatch summary

| Event | Dispatcher | Fired after commit |
|---|---|---|
| `ContractCreated` | `BookingManager::create`, `ContractLifecycleManager::create` | Yes |
| `ContractActivated` | `PaymentVerifierManager::handleDepositFullyPaid` | Yes |
| `ContractTerminated` | `ContractLifecycleManager::terminate` | Yes |
| `ContractExpired` | `ContractLifecycleManager::expire` | Yes |
| `ContractUnitChanged` | `ContractLifecycleManager::changeUnit` | Yes |
| `PaymentVerified` | `PaymentVerifierManager::verifyInternal` | Yes |
| `InvoiceOverdue` | `InvoiceGenerator::markOverdue` | Yes (per invoice) |

---

## Cross-reference

- [[Services Overview]] — service layer called by these use cases
- [[Validation Rules]] — validation system used inside services
- [[AbstractRepository]] — data access layer
- [[Architecture Overview]] — full layer diagram
