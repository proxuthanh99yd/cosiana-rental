---
tags:
  - flows
  - contracts
  - payments
  - lifecycle
aliases:
  - Booking Flow
  - Contract Activation Flow
  - Booking to Contract
---

# Booking to Active Contract

This document describes the full lifecycle from an admin creating a booking through to a contract reaching `active` status with all rent invoices generated.

## Related

- [[Schema Reference]] — Tables written during this flow
- [[Quick Pay Flow]] — Alternative path for immediate payment at booking
- [[Refund Flow]] — What happens when a deposit overpay creates `refundable_amount`
- [[Controllers]] — `BookingCalendarController`, `PaymentController`
- [[AJAX Endpoints]] — `cosiana_contract_detail`, `cosiana_create_tenant`

---

## Sequence Diagram

```mermaid
sequenceDiagram
    actor Admin
    participant BC  as BookingCalendarController
    participant BM  as BookingManager (UseCase)
    participant PC  as PaymentController
    participant PVM as PaymentVerifierManager (UseCase)
    participant DB  as Database

    %% ─── Phase 1: Create Booking ───────────────────────────────────────
    Admin->>BC: POST create booking form<br/>(unit_id, tenant_id, start, end, deposit_amount)
    BC->>BC: check_admin_referer()<br/>current_user_can('manage_options')
    BC->>BM: execute($data)

    BM->>DB: BEGIN TRANSACTION
    BM->>DB: INSERT contracts<br/>status='booking'
    BM->>DB: INSERT invoices<br/>type='deposit', status='pending'
    BM->>DB: COMMIT
    BM-->>BC: Contract $id

    BC->>BC: dispatchAfterCommit(ContractCreated)
    BC-->>Admin: Redirect to contract detail<br/>+ success notice

    %% ─── Phase 2: Record Deposit Payment ───────────────────────────────
    Admin->>PC: POST record payment form<br/>(invoice_id, amount, method)
    PC->>PC: check_admin_referer()
    PC->>PVM: execute($data) — status='pending'

    PVM->>DB: BEGIN TRANSACTION
    PVM->>DB: INSERT payments (status='pending')
    PVM->>DB: COMMIT
    PVM-->>PC: Payment $id

    PC-->>Admin: Redirect to payment list<br/>+ success notice

    %% ─── Phase 3: Verify Payment → Activate Contract ───────────────────
    Admin->>PC: POST ?action=verify&id={payment_id}
    PC->>PC: check_admin_referer('verify_payment_N')
    PC->>PVM: verify($paymentId)

    PVM->>DB: BEGIN TRANSACTION
    PVM->>DB: UPDATE payments SET status='verified', verified_at=NOW()
    PVM->>DB: UPDATE invoices SET paid_amount += amount
    PVM->>DB: INSERT ledger (credit, amount, 'deposit payment verified')

    alt Deposit invoice fully paid
        PVM->>DB: UPDATE contracts SET status='active'
        PVM->>DB: INSERT invoices × N<br/>(type='rent', one per month)
        PVM->>DB: Apply deposit to rent invoices<br/>(reverse-chronological order,<br/>deposit_applied_amount per invoice)
        PVM->>DB: UPDATE contracts SET refundable_amount = excess_deposit
    end

    PVM->>DB: COMMIT
    PVM-->>PC: result

    PC->>PC: dispatchAfterCommit(ContractActivated)
    PC-->>Admin: Redirect + notice
```

---

## Phase 1 — Create Booking

**Entry point:** `BookingCalendarController` (inline modal form) or `ContractController` (full-page form).

**Use case:** `BookingManager::execute()`

### What happens inside the transaction

1. **Validate** unit availability via `UnitAvailabilityPolicy::assertAvailable()`. Throws `UnitNotAvailableException` (409) if the unit has an overlapping `booking` or `active` contract.
2. **Insert contract** with `status = 'booking'`.
3. **Insert deposit invoice** (`type = 'deposit'`, `status = 'pending'`, `total_amount = deposit_amount`).
4. **Commit.**

### Post-commit

- `ContractCreated` event dispatched via `dispatchAfterCommit()`.
- Event listener updates the `availability` table for the contracted date range.

### Contract status after Phase 1

```
booking
```

---

## Phase 2 — Record Deposit Payment

**Entry point:** `PaymentController` (standard form submit).

**Use case:** `PaymentVerifierManager::execute()` with `status = 'pending'`.

At this stage the payment is simply recorded — it is **not** yet verified. A separate explicit verify action is required (Phase 3).

---

## Phase 3 — Verify Payment and Activate Contract

**Entry point:** `PaymentController::handleVerify()` — triggered by the admin clicking "Verify" on the payment list.

**Use case:** `PaymentVerifierManager::verify($paymentId)`

### Inside the transaction

| Step | Operation |
|---|---|
| 1 | Lock the payment row with `SELECT … FOR UPDATE` |
| 2 | Assert payment is `pending` — throws `PaymentAlreadyVerifiedException` (409) if already `verified` or `rejected` |
| 3 | `UPDATE payments SET status = 'verified', verified_at = NOW(), verified_by = $userId` |
| 4 | `UPDATE invoices SET paid_amount = paid_amount + $amount` |
| 5 | Recalculate invoice status: `pending → partial → paid` |
| 6 | `INSERT ledger (credit, amount, 'deposit payment verified')` |
| **If deposit invoice is now fully paid:** | |
| 7 | `UPDATE contracts SET status = 'active'` |
| 8 | Generate monthly rent invoices for every full month between `start_date` and `end_date` |
| 9 | Apply deposit credit to rent invoices in **reverse-chronological order** (most recent first), setting `deposit_applied_amount` per invoice |
| 10 | Any deposit excess → `UPDATE contracts SET refundable_amount = excess` |

### Post-commit

- `ContractActivated` event dispatched via `dispatchAfterCommit()`.
- Listener updates `availability` table to `status = 'booked'` for all dates in the contract range.

### Contract status after Phase 3

```
active
```

---

## Deposit Application Logic

Deposit credit is applied **reverse-chronologically** (latest rent invoice first). This prioritises covering the most recent rent period before older ones, which is the standard practice for Vietnamese rental agreements.

```
Example:
  deposit_amount = 3,000,000 VND
  Monthly rent   = 1,500,000 VND
  Contract term  = 3 months → 3 rent invoices

  Invoice 3 (month 3): deposit_applied = 1,500,000 → fully covered
  Invoice 2 (month 2): deposit_applied = 1,500,000 → fully covered
  Invoice 1 (month 1): deposit_applied = 0          → no deposit left
  refundable_amount  = 0
```

If `deposit_amount > total_rent_due`:

```
  deposit_amount   = 5,000,000
  total rent due   = 3,000,000 (3 months × 1,000,000)
  excess           = 2,000,000
  → contracts.refundable_amount = 2,000,000
```

The `refundable_amount` can be returned to the tenant via the [[Refund Flow]].

---

## Error Cases

| Scenario | Exception | HTTP Status |
|---|---|---|
| Unit already has overlapping booking | `UnitNotAvailableException` | 409 |
| Payment already verified | `PaymentAlreadyVerifiedException` | 409 |
| Invalid state transition | `InvalidStateTransitionException` | 400 |
| Validation failure (missing fields) | `ValidationException` | 422 |
