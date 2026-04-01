---
tags:
  - presentation
  - ajax
  - api
  - wordpress
aliases:
  - AJAX API
  - Admin AJAX Endpoints
---

# AJAX Endpoints

All `wp_ajax_*` hooks are registered in `AppServiceProvider::boot()`. There are **no** `wp_ajax_nopriv_*` hooks — every endpoint requires an authenticated admin user.

## Related

- [[Controllers]] — Controller classes that contain the AJAX methods
- [[Assets]] — `wp_localize_script` payloads that supply nonces to JS
- [[05-Database/Security Model]] — Nonce verification and capability checks

---

## Registration

```php
// Providers/AppServiceProvider.php  ::boot()
add_action('wp_ajax_cosiana_quick_pay',      [$invoiceController, 'ajaxQuickPay']);
add_action('wp_ajax_cosiana_invoice_info',   [$invoiceController, 'ajaxInvoiceInfo']);
// … etc.
```

All handlers call `wp_send_json_success($data)` or `wp_send_json_error($message, $statusCode)` and terminate via `wp_die()`.

---

## Endpoint Reference

### Booking Calendar Endpoints

| `wp_ajax_` hook | Controller method | Nonce action | HTTP |
|---|---|---|---|
| `cosiana_calendar_data` | `BookingCalendarController::ajaxCalendarData` | `cosiana_calendar_nonce` | GET |
| `cosiana_search_tenants` | `BookingCalendarController::ajaxSearchTenants` | `cosiana_calendar_nonce` | GET |
| `cosiana_unit_info` | `BookingCalendarController::ajaxUnitInfo` | `cosiana_calendar_nonce` | GET |
| `cosiana_contract_detail` | `BookingCalendarController::ajaxContractDetail` | `cosiana_calendar_nonce` | GET |
| `cosiana_create_tenant` | `BookingCalendarController::ajaxCreateTenant` | `cosiana_calendar_nonce` | POST |

### Invoice Endpoints

| `wp_ajax_` hook | Controller method | Nonce action | HTTP |
|---|---|---|---|
| `cosiana_quick_pay` | `InvoiceController::ajaxQuickPay` | `cosiana_quick_pay` | POST |
| `cosiana_invoice_info` | `InvoiceController::ajaxInvoiceInfo` | `cosiana_quick_pay` | GET |
| `cosiana_contract_info` | `InvoiceController::ajaxContractInfo` | `cosiana_invoice_form` | GET |

### Contract Endpoints

| `wp_ajax_` hook | Controller method | Nonce action | HTTP |
|---|---|---|---|
| `cosiana_refund` | `ContractController::ajaxRefund` | `cosiana_refund` | POST |

---

## Request / Response Contract

### GET endpoints

Parameters are passed via `$_GET`. All values must be sanitised with `absint()` or `sanitize_text_field()` before use.

```js
// JS caller pattern
fetch(ajaxurl + '?action=cosiana_unit_info&unit_id=5&nonce=' + cosianaL10n.calendarNonce)
  .then(r => r.json())
  .then(({ success, data }) => { /* … */ });
```

### POST endpoints

Parameters are sent as `application/x-www-form-urlencoded` body. Nonce is included as the `nonce` field.

```js
// JS caller pattern
const body = new FormData();
body.append('action',   'cosiana_quick_pay');
body.append('nonce',    cosianaL10n.quickPayNonce);
body.append('invoice_id', invoiceId);
body.append('amount',    amount);
fetch(ajaxurl, { method: 'POST', body });
```

### Success response shape

```json
{
  "success": true,
  "data": { /* endpoint-specific payload */ }
}
```

### Error response shape

```json
{
  "success": false,
  "data": "Human-readable error message"
}
```

HTTP status codes mirror the underlying exception: `422` for validation/business errors, `409` for conflict states (duplicate transaction, already verified payment).

---

## Per-endpoint Details

### `cosiana_calendar_data`

Returns all units with their booking blocks for a given month.

| Parameter | Type | Description |
|---|---|---|
| `year` | int | Calendar year |
| `month` | int | 1–12 |
| `property_id` | int (optional) | Filter by property |

**Response `data`:** array of unit objects, each with a `bookings` array of `{contract_id, start, end, tenant_name, status}`.

---

### `cosiana_search_tenants`

Typeahead search for the inline booking form.

| Parameter | Type | Description |
|---|---|---|
| `q` | string | Search term (min 2 chars) |

**Response `data`:** array of `{id, name, phone}`.

---

### `cosiana_unit_info`

Returns the current occupancy state for a unit.

| Parameter | Type | Description |
|---|---|---|
| `unit_id` | int | Target unit |

**Response `data`:** `{id, code, status, active_contract_id, room_type_name, base_price}`.

---

### `cosiana_contract_detail`

Returns full contract data for the calendar detail popover.

| Parameter | Type | Description |
|---|---|---|
| `contract_id` | int | Target contract |

**Response `data`:** contract row + tenant name + unit code.

---

### `cosiana_create_tenant`

Creates a new tenant inline from the booking form. Validates required fields before persisting.

| Parameter | Type | Description |
|---|---|---|
| `name` | string | Full name |
| `phone` | string (optional) | Phone number |
| `email` | string (optional) | Email address |
| `id_number` | string (optional) | National ID — encrypted at rest |

**Response `data`:** `{id, name, phone}`.

---

### `cosiana_quick_pay`

Records and immediately verifies a payment against an invoice.
See [[Quick Pay Flow]] for the full transaction flow.

| Parameter | Type | Description |
|---|---|---|
| `invoice_id` | int | Target invoice |
| `amount` | int | VND amount (integer) |
| `method` | string | `cash` or `bank_transfer` |
| `transaction_ref` | string (optional) | Bank reference / receipt number |

**Response `data`:** `{payment_id, invoice_status, new_paid_amount}`.

---

### `cosiana_invoice_info`

Returns invoice summary for the quick-pay modal.

| Parameter | Type | Description |
|---|---|---|
| `invoice_id` | int | Target invoice |

**Response `data`:** `{id, invoice_no, total_amount, paid_amount, remaining, status}`.

---

### `cosiana_contract_info`

Returns contract + its open invoices for the invoice create form. Used to pre-populate rent amount and period.

| Parameter | Type | Description |
|---|---|---|
| `contract_id` | int | Target contract |

**Response `data`:** `{contract, open_invoices[]}`.

---

### `cosiana_refund`

Processes a deposit refund against a contract.
See [[Refund Flow]] for the full transaction flow.

| Parameter | Type | Description |
|---|---|---|
| `contract_id` | int | Target contract |
| `amount` | int | VND amount to refund |
| `notes` | string (optional) | Reason / reference |

**Response `data`:** `{refunded, remaining}`.

---

## Security Checklist per Handler

```php
// Every AJAX handler must:
check_ajax_referer($nonceAction, 'nonce');          // CSRF
current_user_can('manage_options') || wp_die(403);  // AuthZ
$id = absint($_POST['invoice_id']);                  // Sanitise
// … business logic …
wp_send_json_success($payload);
```

See [[05-Database/Security Model]] for the full security model.
