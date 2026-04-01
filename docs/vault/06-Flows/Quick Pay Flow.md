---
tags:
  - flows
  - payments
  - invoices
  - ajax
aliases:
  - Quick Pay
  - Quick Pay Flow
  - Inline Payment
---

# Quick Pay Flow

Quick Pay is an AJAX-driven shortcut that **records and immediately verifies** a payment in a single request, without the two-step (record → verify) process used by the standard payment form.

## Related

- [[AJAX Endpoints]] — `cosiana_quick_pay` and `cosiana_invoice_info` endpoints
- [[Booking to Active Contract]] — Full verify flow (two-step version)
- [[Schema Reference]] — `payments`, `invoices`, `ledger` tables
- [[Controllers]] — `InvoiceController`

---

## Sequence Diagram

```mermaid
sequenceDiagram
    actor Admin
    participant JS  as contract.js
    participant IC  as InvoiceController::ajaxQuickPay
    participant QPM as QuickPayManager (UseCase)
    participant DB  as Database

    Admin->>JS: Click "Quick Pay" button on invoice row
    JS->>IC: GET cosiana_invoice_info?invoice_id=N&nonce=...
    IC-->>JS: {id, invoice_no, total_amount, paid_amount, remaining, status}
    JS->>JS: Populate modal with remaining amount

    Admin->>JS: Enter amount + method, submit modal
    JS->>IC: POST cosiana_quick_pay<br/>{invoice_id, amount, method, transaction_ref, nonce}

    IC->>IC: check_ajax_referer('cosiana_quick_pay')<br/>current_user_can('manage_options')

    IC->>QPM: handle($invoiceId, $amount, $method, $ref)

    QPM->>DB: BEGIN TRANSACTION

    QPM->>DB: SELECT * FROM invoices WHERE id=N FOR UPDATE
    note over QPM,DB: Row lock prevents concurrent quick-pay<br/>on the same invoice

    QPM->>QPM: Assert invoice is payable<br/>(status ≠ 'paid', status ≠ 'deleted')

    QPM->>QPM: Assert amount > 0<br/>Assert amount ≤ remaining_amount

    QPM->>DB: INSERT payments<br/>{invoice_id, amount, method, transaction_ref,<br/>idempotency_key, status='verified',<br/>paid_at=NOW(), verified_at=NOW(), verified_by=$userId}

    QPM->>QPM: verifyInternal()<br/>— shared path with PaymentVerifierManager::verify()

    QPM->>DB: UPDATE invoices<br/>SET paid_amount = paid_amount + amount,<br/>status = recalculate()

    QPM->>DB: INSERT ledger<br/>(credit, amount, 'quick pay verified')

    QPM->>DB: COMMIT

    QPM-->>IC: {payment_id, invoice_status, new_paid_amount}

    IC-->>JS: wp_send_json_success({payment_id, invoice_status, new_paid_amount})

    JS->>JS: Update invoice row in-place:<br/>- paid_amount display<br/>- status badge<br/>- hide "Quick Pay" button if fully paid
```

---

## Entry Point

```
POST wp-admin/admin-ajax.php
action=cosiana_quick_pay
```

Registered in `AppServiceProvider::boot()`:

```php
add_action('wp_ajax_cosiana_quick_pay', [$invoiceController, 'ajaxQuickPay']);
```

---

## Request Parameters

| Parameter | Type | Required | Notes |
|---|---|---|---|
| `nonce` | string | Yes | Created with `wp_create_nonce('cosiana_quick_pay')` |
| `invoice_id` | int | Yes | Target invoice |
| `amount` | int | Yes | VND; must be > 0 and ≤ remaining balance |
| `method` | string | Yes | `cash` or `bank_transfer` |
| `transaction_ref` | string | No | Bank reference / receipt; must be unique if provided |

---

## `QuickPayManager::handle()` — Detailed Steps

### 1. Acquire Row Lock

```sql
SELECT * FROM wp_cosiana_invoices WHERE id = ? FOR UPDATE
```

The `FOR UPDATE` lock ensures that two simultaneous quick-pay requests for the same invoice cannot both read a `remaining = 5000` balance and each post `5000`, resulting in an overpayment.

### 2. Assert Invoice Is Payable

The invoice must not be in a terminal state:

```php
if (in_array($invoice['status'], ['paid', 'deleted'], true)) {
    throw new BusinessException('Invoice is not payable.', 'INVOICE_NOT_PAYABLE', 422);
}
```

### 3. Assert Amount Is Valid

```php
$remaining = $invoice['total_amount'] - $invoice['paid_amount'];
if ($amount <= 0 || $amount > $remaining) {
    throw new ValidationException(['amount' => 'Amount must be between 1 and ' . $remaining]);
}
```

### 4. Compute Idempotency Key

To prevent duplicate submissions (e.g., double-click or network retry):

```php
$idempotencyKey = hash('sha256', $invoice['id'] . '|' . $amount . '|' . ($transactionRef ?? ''));
```

If a payment with this key already exists, a `DuplicateTransactionException` (409) is thrown.

### 5. Insert Payment (Pre-verified)

Unlike the standard two-step flow, the payment row is inserted directly with `status = 'verified'`:

```php
$this->paymentRepo->insert([
    'invoice_id'      => $invoiceId,
    'amount'          => $amount,
    'method'          => $method,
    'transaction_ref' => $transactionRef,
    'idempotency_key' => $idempotencyKey,
    'status'          => 'verified',
    'paid_at'         => current_time('mysql'),
    'verified_at'     => current_time('mysql'),
    'verified_by'     => get_current_user_id(),
]);
```

### 6. `verifyInternal()` — Shared Logic

This internal method is also called by `PaymentVerifierManager::verify()`, ensuring the two paths stay in sync:

```php
// Update invoice paid_amount and recalculate status
$newPaidAmount = $invoice['paid_amount'] + $amount;
$newStatus     = match (true) {
    $newPaidAmount >= $invoice['total_amount'] => 'paid',
    $newPaidAmount > 0                         => 'partial',
    default                                    => 'pending',
};
$this->invoiceRepo->update($invoiceId, [
    'paid_amount' => $newPaidAmount,
    'status'      => $newStatus,
]);

// Append ledger credit
$this->ledgerRepo->insert([
    'entity_type' => 'payment',
    'entity_id'   => $paymentId,
    'entry_type'  => 'credit',
    'amount'      => $amount,
    'description' => 'Quick pay verified',
]);
```

---

## Success Response

```json
{
  "success": true,
  "data": {
    "payment_id":     42,
    "invoice_status": "paid",
    "new_paid_amount": 1500000
  }
}
```

The JS handler in `contract.js` uses this payload to update the invoice list row in-place without a page reload.

---

## Error Cases

| Scenario | Exception | HTTP Status |
|---|---|---|
| Invoice already fully paid | `BusinessException` (`INVOICE_NOT_PAYABLE`) | 422 |
| Amount exceeds remaining balance | `ValidationException` | 422 |
| Duplicate idempotency key | `DuplicateTransactionException` | 409 |
| Invalid nonce | `wp_die()` | 403 |
| Insufficient capability | `wp_send_json_error` | 403 |

---

## Difference vs Standard Payment Flow

| Aspect | Standard Flow | Quick Pay |
|---|---|---|
| Steps | Record (pending) → Verify (explicit admin action) | Single POST — record + verify atomically |
| UI | Full-page form → payment list → verify button | Inline modal on invoice list |
| Use case | `PaymentVerifierManager::execute()` + `::verify()` | `QuickPayManager::handle()` |
| Payment initial status | `pending` | `verified` |
| Audit trail | Two audit log entries | One audit log entry |
