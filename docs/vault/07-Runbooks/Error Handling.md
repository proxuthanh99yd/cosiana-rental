---
tags:
  - runbooks
  - error-handling
  - exceptions
  - debugging
aliases:
  - Exception Hierarchy
  - Error Handling
  - Exceptions
---

# Error Handling

The plugin uses a structured exception hierarchy rooted at `RuntimeException`. All domain exceptions carry a human-readable message, a machine-readable error code, and an HTTP status code suitable for AJAX responses.

## Related

- [[Controllers]] — How controllers catch exceptions from use cases
- [[AJAX Endpoints]] — HTTP status codes returned to JavaScript
- [[Cron Jobs]] — Per-item try/catch pattern in background jobs
- [[Quick Pay Flow]] — `DuplicateTransactionException`, `ValidationException`
- [[Refund Flow]] — `InsufficientBalanceException`
- [[Unit Transfer Flow]] — `UnitNotAvailableException`, `InvalidStateTransitionException`

---

## Exception Hierarchy

```
RuntimeException (PHP built-in)
└── BusinessException                    (base for all domain exceptions)
    ├── ValidationException              HTTP 422  — field-level input errors
    ├── EntityNotFoundException          HTTP 404  — record does not exist
    ├── ContractNotFoundException        HTTP 404  — contract-specific 404
    ├── UnitNotAvailableException        HTTP 409  — unit already occupied
    ├── InvalidStateTransitionException  HTTP 400  — illegal lifecycle move
    ├── DuplicateTransactionException    HTTP 409  — idempotency key collision
    ├── PaymentAlreadyVerifiedException  HTTP 409  — payment already processed
    └── InsufficientBalanceException     HTTP 422  — refund exceeds balance
```

---

## `BusinessException`

**File:** `includes/Domain/Exceptions/BusinessException.php` (or `includes/Core/`)

Base class for all domain errors. Constructor signature:

```php
public function __construct(
    string $message,
    protected readonly string $errorCode  = 'BUSINESS_ERROR',
    protected readonly int    $httpStatus = 422,
    ?\Throwable $previous = null,
)
```

| Method | Returns | Description |
|---|---|---|
| `getErrorCode()` | `string` | Machine-readable code, e.g. `'UNIT_NOT_AVAILABLE'` |
| `getHttpStatus()` | `int` | HTTP status to use in AJAX responses |
| `getMessage()` | `string` | Localised human-readable description |

---

## Exception Reference

### `ValidationException`

**HTTP:** 422

Thrown by `Validator` when one or more input fields fail rule checks. Carries a field-keyed error map.

```php
throw new ValidationException([
    'rent_amount' => 'Rent amount is required.',
    'start_date'  => 'Start date must be a valid date.',
]);
```

| Method | Returns |
|---|---|
| `getErrors()` | `array<string, string>` — field → error message |

### `EntityNotFoundException`

**HTTP:** 404

Thrown by repositories when a requested ID does not exist (or is soft-deleted).

```php
throw new EntityNotFoundException("Contract #{$id} not found.");
```

### `ContractNotFoundException`

**HTTP:** 404

Specialisation of `EntityNotFoundException` for the `Contract` entity. Allows catch blocks to distinguish contract-specific 404s from generic missing-entity errors.

### `UnitNotAvailableException`

**HTTP:** 409

Thrown by `UnitAvailabilityPolicy` when a unit has an overlapping booking or active contract.

```php
throw new UnitNotAvailableException(
    "Unit #{$unitId} is not available between {$startDate} and {$endDate}."
);
```

### `InvalidStateTransitionException`

**HTTP:** 400

Thrown when a lifecycle operation is attempted on an entity in an incompatible state.

```php
// e.g., attempting to activate an already-terminated contract
throw new InvalidStateTransitionException(
    "Cannot activate a contract with status 'terminated'."
);
```

### `DuplicateTransactionException`

**HTTP:** 409

Thrown when a `payments.idempotency_key` collision is detected, indicating the same payment was submitted twice (double-click, network retry).

```php
throw new DuplicateTransactionException(
    'A payment with this transaction reference has already been recorded.'
);
```

### `PaymentAlreadyVerifiedException`

**HTTP:** 409

Thrown when an admin attempts to verify (or reject) a payment that is no longer in `pending` status.

```php
throw new PaymentAlreadyVerifiedException(
    "Payment #{$id} has already been {$payment['status']}."
);
```

### `InsufficientBalanceException`

**HTTP:** 422

Thrown by `RefundManager` when the requested refund amount exceeds `contracts.refundable_amount`.

```php
throw new InsufficientBalanceException(
    "Refund amount {$amount} exceeds available balance {$refundable}."
);
```

---

## Controller Error Handling Pattern

### Form-Submitting Actions (`store`, `handleUpdate`)

```php
try {
    $this->useCase->execute($data);
    $this->addNotice('success', __('Saved successfully.', 'cosiana-rental'));
    $this->redirect($this->listUrl());

} catch (ValidationException $e) {
    // Re-render the form with field-level errors and the user's input preserved
    $this->render('form', [
        'errors' => $e->getErrors(),   // array<string, string>
        'input'  => $data,             // raw (but sanitised) POST values
    ]);

} catch (BusinessException $e) {
    // Redirect back to the list with an admin-level error notice
    $this->addNotice('error', $e->getMessage());
    $this->redirect($this->listUrl());
}
```

**Key distinction:**
- `ValidationException` → **stay on form**, show inline field errors
- `BusinessException` → **redirect**, show dismissible admin notice

### Non-Form Actions (`handleDelete`, `handleVerify`, etc.)

These actions have no form to re-render, so all exceptions result in a redirect with a notice:

```php
try {
    $this->useCase->execute($id);
    $this->addNotice('success', __('Done.', 'cosiana-rental'));
} catch (BusinessException $e) {
    $this->addNotice('error', $e->getMessage());
}
$this->redirect($this->listUrl());
```

---

## AJAX Error Handling Pattern

```php
public function ajaxQuickPay(): void
{
    check_ajax_referer('cosiana_quick_pay', 'nonce');
    current_user_can('manage_options') || wp_send_json_error('Forbidden', 403);

    try {
        $result = $this->quickPayManager->handle(
            absint($_POST['invoice_id']),
            absint($_POST['amount']),
            sanitize_text_field($_POST['method']),
            sanitize_text_field($_POST['transaction_ref'] ?? ''),
        );
        wp_send_json_success($result);

    } catch (ValidationException $e) {
        wp_send_json_error(['errors' => $e->getErrors()], 422);

    } catch (BusinessException $e) {
        wp_send_json_error($e->getMessage(), $e->getHttpStatus());

    } catch (\Throwable $e) {
        // Unexpected error — log it and return a generic message
        error_log('[Cosiana] Unexpected error in ajaxQuickPay: ' . $e->getMessage());
        wp_send_json_error(__('An unexpected error occurred.', 'cosiana-rental'), 500);
    }
}
```

JavaScript in `contract.js` checks `response.success` and uses `response.data` as the error message for toast notifications.

---

## Cron Job Error Handling Pattern

See [[Cron Jobs]] for full detail. The pattern is: per-item try/catch, log to `error_log`, continue processing remaining items.

```php
foreach ($items as $item) {
    try {
        $this->processItem($item);
    } catch (\Throwable $e) {
        $this->logger->error('Job failed for item ' . $item['id'] . ': ' . $e->getMessage());
        // Do not re-throw — next item must still be processed
    }
}
```

---

## Logging

The plugin wraps `error_log()` in a `Logger` class. All caught exceptions in AJAX handlers and cron jobs are logged before the user-facing response is sent:

```php
// includes/Core/Logger.php
public function error(string $message, array $context = []): void
{
    error_log('[Cosiana] ' . $message . (!empty($context) ? ' | ' . json_encode($context) : ''));
}
```

Entries appear in the PHP error log (typically `wp-content/debug.log` when `WP_DEBUG_LOG` is enabled).

---

## Debugging Tips

| Symptom | Check |
|---|---|
| AJAX returns 403 with no body | Nonce expired or `manage_options` cap missing |
| AJAX returns 409 | Duplicate payment submission or unit conflict |
| AJAX returns 422 with `errors` array | Validation failure — inspect `response.data.errors` |
| Cron job silently does nothing | Check PHP error log for `[Cosiana]` prefixed entries |
| Form re-renders without saving | `ValidationException` thrown — inspect inline field errors |
| "Unexpected error" toast | Unhandled `\Throwable` — enable `WP_DEBUG_LOG` and check `debug.log` |
