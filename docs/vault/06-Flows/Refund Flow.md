---
tags:
  - flows
  - contracts
  - payments
  - refund
  - ajax
aliases:
  - Deposit Refund
  - Refund Flow
  - Contract Refund
---

# Refund Flow

A deposit refund returns part or all of `contracts.refundable_amount` to the tenant. The operation is AJAX-driven, atomic, and appends to the ledger and audit log without modifying any existing rows other than decrementing `refundable_amount`.

## Related

- [[Schema Reference]] — `contracts.refundable_amount`, `ledger`, `audit_logs`
- [[Booking to Active Contract]] — How `refundable_amount` is populated after deposit verification
- [[AJAX Endpoints]] — `cosiana_refund` endpoint
- [[Controllers]] — `ContractController::ajaxRefund`
- [[Error Handling]] — `InsufficientBalanceException`, `BusinessException`

---

## Sequence Diagram

```mermaid
sequenceDiagram
    actor Admin
    participant JS  as contract.js
    participant CC  as ContractController::ajaxRefund
    participant RM  as RefundManager (UseCase)
    participant DB  as Database

    Admin->>JS: Click "Refund" button on contract detail panel
    JS->>JS: Open refund modal<br/>(pre-filled with refundable_amount)

    Admin->>JS: Enter amount + notes, click Confirm
    JS->>CC: POST cosiana_refund<br/>{contract_id, amount, notes, nonce}

    CC->>CC: check_ajax_referer('cosiana_refund')<br/>current_user_can('manage_options')

    CC->>RM: handle($contractId, $amount, $notes)

    RM->>DB: BEGIN TRANSACTION

    RM->>DB: SELECT contracts WHERE id=? FOR UPDATE
    RM->>RM: Assert amount > 0<br/>Assert amount ≤ refundable_amount<br/>→ InsufficientBalanceException if over

    RM->>DB: UPDATE contracts<br/>SET refundable_amount = refundable_amount - amount<br/>(atomic SQL, no PHP arithmetic)

    RM->>DB: INSERT ledger<br/>{entity_type='contract', entity_id,<br/>entry_type='debit', amount,<br/>description='Deposit refund'}

    RM->>DB: INSERT audit_logs<br/>{action='contract.refund', entity='contract',<br/>entity_id, before_data, after_data, user_id}

    RM->>DB: COMMIT

    RM-->>CC: {refunded: amount, remaining: new_refundable_amount}

    CC-->>JS: wp_send_json_success({refunded, remaining})

    JS->>JS: Update refundable_amount display<br/>Show success toast
```

---

## Entry Point

```
POST wp-admin/admin-ajax.php
action=cosiana_refund
```

Registered in `AppServiceProvider::boot()`:

```php
add_action('wp_ajax_cosiana_refund', [$contractController, 'ajaxRefund']);
```

---

## Request Parameters

| Parameter | Type | Required | Notes |
|---|---|---|---|
| `nonce` | string | Yes | Created with `wp_create_nonce('cosiana_refund')` |
| `contract_id` | int | Yes | Target contract |
| `amount` | int | Yes | VND; must be > 0 and ≤ `contracts.refundable_amount` |
| `notes` | string | No | Reason / reference (stored in audit log `after_data`) |

---

## `RefundManager::handle()` — Detailed Steps

### Step 1 — Lock Contract Row

```sql
SELECT * FROM wp_cosiana_contracts WHERE id = ? FOR UPDATE
```

Prevents two concurrent refund requests from both reading the same `refundable_amount` and each approving a refund that would collectively exceed the available balance.

### Step 2 — Validate Amount

```php
if ($amount <= 0) {
    throw new ValidationException(['amount' => 'Amount must be greater than zero.']);
}

if ($amount > $contract['refundable_amount']) {
    throw new InsufficientBalanceException(
        sprintf(
            'Refund amount %d exceeds refundable balance %d.',
            $amount,
            $contract['refundable_amount']
        )
    );
}
```

### Step 3 — Atomic Decrement

The decrement is performed **in SQL**, not by reading the value into PHP and writing back. This prevents a TOCTOU race even with the row lock, as an extra safety layer:

```php
$wpdb->query(
    $wpdb->prepare(
        "UPDATE {$wpdb->prefix}cosiana_contracts
         SET refundable_amount = refundable_amount - %d
         WHERE id = %d AND refundable_amount >= %d",
        $amount,
        $contractId,
        $amount
    )
);

if ($wpdb->rows_affected === 0) {
    throw new InsufficientBalanceException('Refund failed: balance changed concurrently.');
}
```

The `AND refundable_amount >= %d` condition acts as an optimistic concurrency guard.

### Step 4 — Ledger Entry

```php
$this->ledgerRepo->insert([
    'entity_type' => 'contract',
    'entity_id'   => $contractId,
    'entry_type'  => 'debit',
    'amount'      => $amount,
    'description' => 'Deposit refund' . ($notes ? ': ' . $notes : ''),
]);
```

The ledger is **append-only** — this is always an `INSERT`, never an `UPDATE`.

### Step 5 — Audit Log

```php
$this->auditLog->log(
    action:   'contract.refund',
    entity:   'contract',
    entityId: $contractId,
    before:   ['refundable_amount' => $contract['refundable_amount']],
    after:    ['refundable_amount' => $contract['refundable_amount'] - $amount, 'notes' => $notes],
);
```

---

## Success Response

```json
{
  "success": true,
  "data": {
    "refunded":   500000,
    "remaining":  1000000
  }
}
```

`contract.js` uses this response to update the refundable amount display in the contract detail panel without a page reload.

---

## Preconditions

| Condition | Source |
|---|---|
| `contracts.refundable_amount > 0` | Set during [[Booking to Active Contract]] Phase 3 when deposit exceeds total rent |
| Contract must not be soft-deleted | `AbstractRepository` filters `deleted_at IS NULL` |

A contract can be refunded regardless of its status (`active`, `terminated`, `expired`) — the status is not checked. The only requirement is that `refundable_amount >= requested_amount`.

---

## Error Cases

| Scenario | Exception | HTTP Status |
|---|---|---|
| Amount ≤ 0 | `ValidationException` | 422 |
| Amount > refundable_amount | `InsufficientBalanceException` | 422 |
| Concurrent race (rows_affected = 0) | `InsufficientBalanceException` | 422 |
| Invalid nonce | `wp_die()` | 403 |
| Insufficient capability | `wp_send_json_error` | 403 |
| Contract not found | `EntityNotFoundException` | 404 |
