---
tags:
  - flows
  - contracts
  - units
  - transfers
aliases:
  - Unit Transfer
  - Change Unit Flow
  - Contract Transfer
---

# Unit Transfer Flow

The unit transfer (change-unit) operation moves an active contract from one unit to another. It is an atomic operation: the old unit is vacated, the new unit is occupied, and any rent difference is captured as an adjustment invoice — all within a single database transaction.

## Related

- [[Schema Reference]] — `contracts`, `transfers`, `invoices`, `ledger` tables
- [[Booking to Active Contract]] — Prerequisites: contract must be `active`
- [[Controllers]] — `ContractController` (`change-unit` action)
- [[Error Handling]] — `UnitNotAvailableException`, `InvalidStateTransitionException`

---

## Sequence Diagram

```mermaid
sequenceDiagram
    actor Admin
    participant CC   as ContractController
    participant CLM  as ContractLifecycleManager (UseCase)
    participant UAP  as UnitAvailabilityPolicy
    participant DB   as Database

    Admin->>CC: POST ?action=change-unit<br/>{contract_id, to_unit_id, new_rent, effective_date, notes}
    CC->>CC: check_admin_referer('change_unit')<br/>current_user_can('manage_options')

    CC->>CLM: changeUnit($contractId, $toUnitId, $newRent, $effectiveDate)

    CLM->>DB: BEGIN TRANSACTION

    CLM->>DB: SELECT contracts WHERE id=? FOR UPDATE
    CLM->>CLM: Assert status = 'active'<br/>→ InvalidStateTransitionException if not
    CLM->>CLM: Assert contract.unit_id = from_unit_id<br/>→ BusinessException if mismatch

    CLM->>UAP: assertAvailable($toUnitId, $effectiveDate, $endDate)
    UAP->>DB: SELECT contracts with overlapping dates<br/>for to_unit_id
    UAP-->>CLM: OK (or throw UnitNotAvailableException)

    CLM->>DB: INSERT transfers<br/>{contract_id, from_unit_id, to_unit_id,<br/>old_rent, new_rent, effective_date}

    CLM->>DB: UPDATE contracts<br/>SET unit_id=to_unit_id, rent_amount=new_rent

    alt new_rent > old_rent (price increase)
        CLM->>DB: INSERT invoices<br/>type='adjustment',<br/>total_amount = (new_rent - old_rent),<br/>period_start = effective_date
        CLM->>DB: INSERT ledger<br/>(debit, adjustment_amount, 'rent adjustment on unit transfer')
    end

    CLM->>DB: COMMIT

    CLM->>CLM: dispatchAfterCommit(ContractUnitChanged)

    CLM-->>CC: transfer_id
    CC-->>Admin: Redirect to contract detail<br/>+ success notice
```

---

## Entry Point

```
POST /wp-admin/admin.php?page=cosiana-rental-contracts&action=change-unit
```

`ContractController` dispatches `change-unit` in its `index()` routing `match`.

---

## Request Parameters

| Parameter | Type | Required | Notes |
|---|---|---|---|
| `contract_id` | int | Yes | Must be an `active` contract |
| `to_unit_id` | int | Yes | Target unit — must not overlap with existing contracts |
| `new_rent` | int | Yes | New monthly rent in VND; can be lower, equal, or higher than `old_rent` |
| `effective_date` | date | Yes | `YYYY-MM-DD`; must be ≥ today and ≥ `contract.start_date` |
| `notes` | string | No | Transfer reason / memo |

---

## `ContractLifecycleManager::changeUnit()` — Detailed Steps

### Step 1 — Lock and Assert Contract State

The contract row is locked with `SELECT … FOR UPDATE` to prevent concurrent transfers on the same contract.

```php
if ($contract['status'] !== 'active') {
    throw new InvalidStateTransitionException(
        "Cannot transfer a contract with status '{$contract['status']}'."
    );
}
```

### Step 2 — Assert From-Unit Consistency

```php
if ((int) $contract['unit_id'] !== $fromUnitId) {
    throw new BusinessException('Contract is not currently assigned to the specified unit.');
}
```

This guard protects against race conditions where the unit was already changed by another request.

### Step 3 — Assert To-Unit Availability

`UnitAvailabilityPolicy::assertAvailable()` queries for any `booking` or `active` contract on `to_unit_id` that overlaps the range `[effective_date, contract.end_date]`.

```php
// Throws UnitNotAvailableException (409) if the unit is occupied
$this->availabilityPolicy->assertAvailable($toUnitId, $effectiveDate, $contract['end_date']);
```

### Step 4 — Create Transfer Record

```php
$this->transferRepo->insert([
    'contract_id'   => $contractId,
    'from_unit_id'  => $fromUnitId,
    'to_unit_id'    => $toUnitId,
    'old_rent'      => $contract['rent_amount'],
    'new_rent'      => $newRent,
    'effective_date'=> $effectiveDate,
    'notes'         => $notes,
]);
```

The `transfers` table is an immutable audit trail of all unit changes for a contract.

### Step 5 — Update Contract

```php
$this->contractRepo->update($contractId, [
    'unit_id'     => $toUnitId,
    'rent_amount' => $newRent,
]);
```

### Step 6 — Adjustment Invoice (Conditional)

An adjustment invoice is created **only** when `new_rent > old_rent`:

```php
$priceDiff = $newRent - $contract['rent_amount'];
if ($priceDiff > 0) {
    $this->invoiceRepo->insert([
        'contract_id'  => $contractId,
        'type'         => 'adjustment',
        'total_amount' => $priceDiff,
        'period_start' => $effectiveDate,
        'status'       => 'pending',
        'due_date'     => $effectiveDate,
    ]);
    $this->ledgerRepo->insert([
        'entity_type' => 'contract',
        'entity_id'   => $contractId,
        'entry_type'  => 'debit',
        'amount'      => $priceDiff,
        'description' => 'Rent adjustment on unit transfer',
    ]);
}
```

If `new_rent < old_rent` (rent decrease), no adjustment invoice is generated. The lower rent applies to all future monthly invoices.
If `new_rent === old_rent`, no adjustment invoice is generated.

### Step 7 — Post-Commit Event

```php
$this->events->dispatchAfterCommit(new ContractUnitChanged(
    contractId: $contractId,
    fromUnitId: $fromUnitId,
    toUnitId:   $toUnitId,
    oldRent:    $contract['rent_amount'],
    newRent:    $newRent,
));
```

Event listeners update the `availability` table: the old unit's dates are freed, the new unit's dates are marked `booked`.

---

## State Changes Summary

| Entity | Before | After |
|---|---|---|
| `contracts.unit_id` | `from_unit_id` | `to_unit_id` |
| `contracts.rent_amount` | `old_rent` | `new_rent` |
| `contracts.status` | `active` | `active` (unchanged) |
| `transfers` | — | New row inserted |
| `invoices` | Existing monthly invoices unchanged | New `adjustment` invoice if price increased |
| `availability` (from unit) | `booked` | `available` |
| `availability` (to unit) | `available` | `booked` |

---

## Error Cases

| Scenario | Exception | HTTP Status |
|---|---|---|
| Contract not `active` | `InvalidStateTransitionException` | 400 |
| From-unit mismatch | `BusinessException` | 422 |
| To-unit has overlapping contract | `UnitNotAvailableException` | 409 |
| Validation failure (missing fields, bad date) | `ValidationException` | 422 |
