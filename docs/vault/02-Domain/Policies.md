---
tags:
  - domain
  - policies
  - business-rules
aliases:
  - Domain Policies
  - Policies
---

# Domain Policies

All policies live in `includes/Domain/Policies/`.
They implement **pre-condition guards** — pure business rules that run
_before_ any state mutation is attempted. Policies are instantiated by the
DI container and injected into use cases.

Policies operate on `array<string, mixed>` data (raw repository rows), not on
entity objects. This keeps them decoupled from hydration logic and fast to
call without full object reconstruction.

All exceptions thrown are subclasses of
`Cosiana\Core\Exceptions\BusinessException` (HTTP 400 by default) or its
specialised subtypes.

---

## Exception Hierarchy

```
RuntimeException
└── BusinessException                   (error_code, http_status)
    ├── InvalidStateTransitionException  INVALID_STATE_TRANSITION
    ├── UnitNotAvailableException        UNIT_NOT_AVAILABLE  (HTTP 409)
    └── PaymentAlreadyVerifiedException  PAYMENT_ALREADY_VERIFIED  (HTTP 409)
```

`BusinessException::toArray()` returns `['error_code' => ..., 'message' => ...]`
and is used by AJAX handlers to build JSON error responses.

---

## ContractPolicy

**File:** `includes/Domain/Policies/ContractPolicy.php`
**Namespace:** `Cosiana\Domain\Policies`

Guards lifecycle transitions and destructive operations on contracts.

```php
class ContractPolicy
```

### assertCanActivate

```php
public function assertCanActivate(array $contract): void
```

**Pre-condition:** `contract['status'] === 'booking'`
**Throws:** `InvalidStateTransitionException('contract', $currentStatus, 'activate')`

Called by the activation use-case before `Contract::activate()`.
Only a `booking` contract may be moved to `active`.

### assertCanTerminate

```php
public function assertCanTerminate(array $contract): void
```

**Pre-condition:** `contract['status'] ∈ {booking, active}`
**Throws:** `InvalidStateTransitionException('contract', $currentStatus, 'terminate')`

Both `booking` and `active` contracts may be terminated (e.g. cancellation
before move-in, or early break of lease).
`terminated` and `expired` contracts cannot be terminated again.

### assertCanDelete

```php
public function assertCanDelete(array $contract): void
```

**Pre-condition:** `contract['status'] !== 'active'`
**Throws:** `BusinessException('Active contracts cannot be deleted. Terminate the contract first.', 'CANNOT_DELETE_ACTIVE_CONTRACT')`

Active contracts must be terminated before deletion to preserve financial
history. `booking`, `terminated`, and `expired` contracts may be soft-deleted.

### Decision table

| Current Status | assertCanActivate | assertCanTerminate | assertCanDelete |
|---|---|---|---|
| `booking` | ✅ | ✅ | ✅ |
| `active` | ❌ | ✅ | ❌ |
| `terminated` | ❌ | ❌ | ✅ |
| `expired` | ❌ | ❌ | ✅ |

---

## PaymentPolicy

**File:** `includes/Domain/Policies/PaymentPolicy.php`
**Namespace:** `Cosiana\Domain\Policies`

Guards verification, rejection, editing, and deletion of payments.
All four operations are restricted to `pending` payments.

```php
class PaymentPolicy
```

### assertCanVerify

```php
public function assertCanVerify(array $payment): void
```

**Pre-condition:** `payment['status'] === 'pending'`
**Throws:**
- `PaymentAlreadyVerifiedException($paymentId)` — if status is `verified` (HTTP 409)
- `BusinessException('...current status is "..."', 'PAYMENT_NOT_PENDING')` — for any other non-pending status

### assertCanReject

```php
public function assertCanReject(array $payment): void
```

**Pre-condition:** `payment['status'] === 'pending'`
**Throws:**
- `PaymentAlreadyVerifiedException($paymentId)` — if already verified
- `BusinessException('...', 'PAYMENT_NOT_PENDING')` — for other non-pending statuses

### assertCanEdit

```php
public function assertCanEdit(array $payment): void
```

**Pre-condition:** `payment['status'] === 'pending'`
**Throws:** `\LogicException('Payment #N cannot be edited: only pending payments may be updated.')`

### assertCanDelete

```php
public function assertCanDelete(array $payment): void
```

**Pre-condition:** `payment['status'] === 'pending'`
**Throws:** `\LogicException('Payment #N cannot be deleted: only pending payments may be deleted.')`

### Decision table

| Current Status | assertCanVerify | assertCanReject | assertCanEdit | assertCanDelete |
|---|---|---|---|---|
| `pending` | ✅ | ✅ | ✅ | ✅ |
| `verified` | ❌ `PaymentAlreadyVerifiedException` | ❌ `PaymentAlreadyVerifiedException` | ❌ `LogicException` | ❌ `LogicException` |
| `rejected` | ❌ `BusinessException` | ❌ `BusinessException` | ❌ `LogicException` | ❌ `LogicException` |

---

## UnitAvailabilityPolicy

**File:** `includes/Domain/Policies/UnitAvailabilityPolicy.php`
**Namespace:** `Cosiana\Domain\Policies`

Guards unit occupancy — ensures a unit is free before a new contract or
transfer is created. Has a read-only dependency on `ContractRepository`.

```php
class UnitAvailabilityPolicy {
    public function __construct(
        private readonly ContractRepository $contractRepo,
    ) {}
}
```

### assertAvailable

```php
public function assertAvailable(int $unitId): void
```

**Pre-condition:** `ContractRepository::hasActiveContract($unitId) === false`
**Throws:** `UnitNotAvailableException($unitId)` — error code `UNIT_NOT_AVAILABLE`, HTTP 409

Called before creating a new contract to guarantee a unit has no current
active occupant. Does not check `booking` status — a unit with only a booking
contract is still considered available for a new booking (policy choice).

### assertAvailableForTransfer

```php
public function assertAvailableForTransfer(int $toUnitId): void
```

**Pre-condition:** `ContractRepository::hasActiveContract($toUnitId) === false`
**Throws:** `BusinessException('The destination unit already has an active contract.', 'TO_UNIT_HAS_ACTIVE_CONTRACT')`

Called by the transfer use-case before moving a tenant to a different unit.
Uses a distinct exception message to differentiate from a plain new-contract
availability check in error responses.

### Distinction between the two methods

| Method | Use case | Exception type |
|---|---|---|
| `assertAvailable` | New contract / booking | `UnitNotAvailableException` (HTTP 409) |
| `assertAvailableForTransfer` | Unit transfer on existing contract | `BusinessException` (HTTP 400) |

---

## See also

- [[Entities]] — entity state machines that policies guard
- [[Entity Relationship Diagram]] — structural context
- [[Events]] — events dispatched after a policy-guarded transition succeeds
