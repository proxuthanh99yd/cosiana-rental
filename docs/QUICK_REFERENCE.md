# Quick Reference Guide — Cosiana Patterns

## File Quick Lookup

### Controllers
- **InvoiceController** → `/includes/Admin/Controllers/InvoiceController.php`
  - `ajaxQuickPay()` (line 191) — Handle payment via modal
  - `ajaxInvoiceInfo()` (line 229) — Fetch invoice details
  - `ajaxContractInfo()` (line 262) — Fetch contract details for auto-fill
  - `store()` (line 103) — Create new invoice
  - `handleUpdate()` (line 126) — Update existing invoice

- **ContractController** → `/includes/Admin/Controllers/ContractController.php`
  - `ajaxRefund()` (line 484) — Process refund from contract credit
  - `edit()` (line 120) — Display contract with financial summary

### Services
- **InvoiceService** → `/includes/Services/InvoiceService.php`
  - `create()` — Create invoice with validation
  - `createDepositInvoice()` — Auto-create deposit invoice
  - `update()` — Update invoice fields
  - `delete()` — Delete unpaid invoices only

- **PaymentService** → `/includes/Services/PaymentService.php`
  - `create()` — Create payment record
  - `verify()` — Mark payment as verified & update invoice

### UseCases
- **QuickPayManager** → `/includes/UseCases/QuickPayManager.php`
  - `handle()` — Create + verify payment atomically

- **InvoiceGenerator** → `/includes/UseCases/InvoiceGenerator.php`
  - `create()` — Transactional invoice creation
  - `update()` — Transactional invoice update

- **RefundManager** → `/includes/UseCases/RefundManager.php`
  - `handle()` — Process refund atomically

### JavaScript
- **contract.js** → `/assets/js/contract.js`
  - `initQuickPay()` (line 165) — Set up quick pay handlers
  - `openQuickPayModal()` (line 181) — Fetch & show modal
  - `renderQuickPayModal()` (line 199) — Render modal UI
  - `initRefund()` (line 317) — Set up refund handlers
  - `renderRefundModal()` (line 334) — Render refund modal
  - `initChangeUnitCalculator()` (line 19) — Price calculator
  - `initContractDuration()` (line 448) — Duration display

- **shared.js** → `/assets/js/shared.js`
  - `cosianaToast()` (line 9) — Show notification
  - `cosianaConfirm()` (line 49) — Show confirmation dialog
  - `escHtmlGlobal()` (line 106) — Escape HTML safely

### Configuration
- **AppServiceProvider** → `/includes/Providers/AppServiceProvider.php`
  - AJAX hook registration (lines 156-210)
  - Nonce creation (lines 246-248)
  - Asset enqueue (lines 214-311)

### Templates
- **Contract Form** → `/templates/admin/contracts/form.php`
  - Quick Pay action button (line 150)
  - Refund action button (line 207)
  - Financial Summary table (line 318)

---

## Nonce Quick Reference

| Feature | Nonce Action | Nonce Variable | Created Line |
|---------|--------------|----------------|--------------|
| Quick Pay | `cosiana_quick_pay` | `cosianaL10n.quickPayNonce` | AppServiceProvider:246 |
| Refund | `cosiana_refund` | `cosianaL10n.refundNonce` | AppServiceProvider:247 |
| Invoice Form | `cosiana_invoice_form` | `cosianaL10n.invoiceFormNonce` | AppServiceProvider:248 |
| Invoice Controller | `cosiana_invoice` | — | InvoiceController:35 |
| Contract Controller | `cosiana_contract` | — | ContractController:45 |

**Validation:**
- Form POST: `$request->requireNonce($action)`
- AJAX GET/POST: `check_ajax_referer($action, '_nonce')`

---

## AJAX Action Quick Reference

| AJAX Action | HTTP Method | Nonce | Controller::Method | Returns |
|-------------|-------------|-------|-------------------|---------|
| `cosiana_quick_pay` | POST | cosiana_quick_pay | InvoiceController::ajaxQuickPay | `{success, data.message, data.payment_id, data.invoice_status}` |
| `cosiana_invoice_info` | GET | cosiana_quick_pay | InvoiceController::ajaxInvoiceInfo | `{success, data.invoice_no, data.total_amount, data.paid_amount, data.deposit_applied, data.remaining}` |
| `cosiana_contract_info` | GET | cosiana_invoice_form | InvoiceController::ajaxContractInfo | `{success, data.contract_no, data.rent_amount, data.start_date, data.end_date, data.deposit_amount}` |
| `cosiana_refund` | POST | cosiana_refund | ContractController::ajaxRefund | `{success, data.message, data.refunded, data.remaining}` |

---

## Data Formats

### Quick Pay Payload
```javascript
{
    action: 'cosiana_quick_pay',
    _nonce: 'xxx...',
    invoice_id: 123,
    amount: 5000000,
    method: 'cash' // or 'bank_transfer'
}
```

### Refund Payload
```javascript
{
    action: 'cosiana_refund',
    _nonce: 'xxx...',
    contract_id: 456,
    amount: 2000000,
    method: 'bank_transfer' // or 'cash'
}
```

### Invoice Info Response
```json
{
    "success": true,
    "data": {
        "invoice_no": "INV-202603-0001",
        "total_amount": 10000000,
        "paid_amount": 3000000,
        "deposit_applied": 2000000,
        "remaining": 5000000,
        "status": "partial"
    }
}
```

### Quick Pay Response
```json
{
    "success": true,
    "data": {
        "message": "Payment recorded and verified.",
        "payment_id": 789,
        "invoice_status": "paid"
    }
}
```

### Error Response
```json
{
    "success": false,
    "data": {
        "message": "Amount exceeds remaining balance 5000000."
    }
}
```

---

## CSS Classes for Modals

### Overlay & Modal
- `.cosiana-confirm-overlay` — Dark overlay
- `.cosiana-confirm-overlay--open` — Animation class
- `.cosiana-confirm-modal` — Modal container
- `.cosiana-quick-pay-modal` — Quick pay variant
- `.cosiana-refund-modal` — Refund variant (inherits from quick-pay-modal)

### Modal Sections
- `.cosiana-confirm__title` — Header
- `.cosiana-confirm__message` — Message text
- `.cosiana-quick-pay__info` — Info table section
- `.cosiana-quick-pay__table` — Table of amounts
- `.cosiana-quick-pay__form` — Form section
- `.cosiana-quick-pay__field` — Form field (label + input)
- `.cosiana-confirm__actions` — Button row

### Form Elements
- `.cosiana-quick-pay__amount` — Amount input
- `.cosiana-quick-pay__method` — Method select
- `.cosiana-quick-pay__submit` — Submit button

### Buttons
- `.cosiana-btn` — Base button
- `.cosiana-btn--primary` — Primary (blue)
- `.cosiana-btn--ghost` — Ghost (transparent)
- `.cosiana-btn--danger` — Danger (red)
- `.cosiana-confirm__cancel` — Cancel button
- `.cosiana-quick-pay__submit` — Quick pay submit
- `.cosiana-refund__submit` — Refund submit

### Link Triggers
- `.cosiana-quick-pay-link` — Quick pay trigger (on invoice)
- `.cosiana-refund-link` — Refund trigger (on contract)
- `.cosiana-delete-link` — Delete trigger (auto-handled)

---

## Localization Keys

### UI Labels
```javascript
quickPayTitle       // "Quick Pay"
refundTitle         // "Refund Credit"
quickPayConfirm     // "Confirm Payment"
refundConfirm       // "Confirm Refund"
cancelText          // "Cancel"
processing          // "Processing..."
```

### Field Labels
```javascript
quickPayTotal       // "Total Amount"
quickPayPaid        // "Paid"
quickPayDeposit     // "Deposit Applied"
quickPayRemaining   // "Remaining"
quickPayAmount      // "Payment Amount"
quickPayMethod      // "Payment Method"
refundAvailable     // "Available Credit"
refundAmount        // "Refund Amount"
refundMethod        // "Refund Method"
```

### Methods
```javascript
methodCash          // "Cash"
methodBank          // "Bank Transfer"
```

### Messages
```javascript
quickPaySuccess     // "Payment recorded and verified."
refundSuccess       // "Refund processed successfully."
```

### Error Messages
```javascript
confirmDelete       // "Are you sure you want to delete this item?..."
confirmTerminate    // "Are you sure you want to terminate this contract?"
```

---

## Implementation Checklist

### For New AJAX Endpoint

- [ ] **PHP**
  - [ ] Add method to controller
  - [ ] Call `check_ajax_referer('action_name', '_nonce')`
  - [ ] Check `current_user_can('manage_options')`
  - [ ] Extract & sanitize POST/GET data
  - [ ] Validate data
  - [ ] Call UseCase with transactional logic
  - [ ] Use try-catch for exceptions
  - [ ] Respond with `wp_send_json_success()` or `wp_send_json_error()`

- [ ] **JavaScript**
  - [ ] Add init function: `function init[Feature]() { ... }`
  - [ ] Call from `DOMContentLoaded`
  - [ ] Set up event listeners on trigger elements
  - [ ] Create modal function: `function render[Feature]Modal() { ... }`
  - [ ] Fetch invoice/contract data first if needed
  - [ ] Build FormData with action & nonce
  - [ ] Disable button during fetch
  - [ ] Handle success: close, toast, reload
  - [ ] Handle error: re-enable button, show error toast

- [ ] **Configuration (AppServiceProvider)**
  - [ ] Register AJAX hook: `add_action('wp_ajax_cosiana_xxx', function () { ... })`
  - [ ] Create nonce: `'xxxNonce' => wp_create_nonce('cosiana_xxx')`
  - [ ] Add l10n strings for UI & messages

- [ ] **Template**
  - [ ] Add trigger link/button with data attributes
  - [ ] Apply `.cosiana-[feature]-link` class
  - [ ] Set `data-*` attributes for JavaScript

### For New Invoice Type

- [ ] **InvoiceService::create()**
  - [ ] Update validation rules if needed
  - [ ] Add type to contract status check logic
  - [ ] Test: "Can deposit invoice be created only for booking contracts?"

- [ ] **Contract lifecycle**
  - [ ] Ensure correct invoice type auto-generated on contract creation

- [ ] **Financial Summary**
  - [ ] Update ContractController::edit() calculation if type affects balance

### For New Payment Method

- [ ] **PaymentService**
  - [ ] Add method to InArrayRule validation
  - [ ] Update l10n keys for method label

- [ ] **Ledger & Audit**
  - [ ] Ensure method is logged with payment

---

## Testing Scenarios

### Quick Pay
1. [ ] Amount validation: reject if > remaining
2. [ ] Amount validation: reject if <= 0
3. [ ] Status validation: reject if invoice already paid
4. [ ] Concurrent payment: test row locking
5. [ ] Invoice status update: pending → partial → paid
6. [ ] Deposit applied: verify deposit amount deducted correctly
7. [ ] Audit log: verify action recorded

### Refund
1. [ ] Amount validation: reject if > available credit
2. [ ] Amount validation: reject if <= 0
3. [ ] Contract status: allow refund on active, terminated, expired
4. [ ] Refundable amount decrease: verify ledger updated
5. [ ] Remaining balance: verify calculation correct
6. [ ] Audit log: verify action recorded

### Invoice Creation
1. [ ] Deposit invoice: only for booking contracts
2. [ ] Rent invoice: only for active contracts
3. [ ] Invoice number: verify format INV-YYYYMM-XXXX
4. [ ] Sequence: verify increments per month
5. [ ] Default values: paid_amount=0, status=pending
6. [ ] Audit log: verify action recorded

---

## Performance Considerations

### Database
- Quick Pay uses `SELECT ... FOR UPDATE` — keep transaction short
- Invoice creation is single INSERT — acceptable
- Refund uses single UPDATE on contract table — acceptable

### JavaScript
- Modal uses requestAnimationFrame for animations — efficient
- Form data is FormData object — efficient
- No polling — webhook-style (reload page)

### Caching
- None currently — all data fresh
- Consider caching invoice list if performance issues arise

---

## Security Considerations

1. **Nonces**: All AJAX endpoints verify nonces
2. **Capabilities**: All endpoints check `current_user_can('manage_options')`
3. **Data Validation**: All input validated before use
4. **SQL Injection**: Using prepared statements (repository layer)
5. **XSS**: Using `escHtmlGlobal()` for all user-facing strings
6. **CSRF**: Nonces protect form submissions

---

## Debugging Tips

### AJAX Requests Not Working
- [ ] Check nonce exists: `console.log(cosianaL10n)`
- [ ] Check action name matches: `cosiana_xxx` in both JS & PHP
- [ ] Check HTTP status: should be 200 for success/error, other for network issues
- [ ] Check response format: must be JSON with `success` boolean

### Modal Not Showing
- [ ] Check trigger element exists: `document.querySelectorAll('.cosiana-quick-pay-link')`
- [ ] Check event listener attached: `element.addEventListener('click', ...)`
- [ ] Check modal overlay created: inspect `document.body.appendChild(overlay)`
- [ ] Check CSS loaded: inspect `.cosiana-confirm-overlay` styles

### Data Not Updated
- [ ] Check transaction committed: verify no errors in UseCase
- [ ] Check audit logged: inspect audit log table
- [ ] Check row locking released: verify no stuck transactions

---

## Related Documentation

- `PATTERNS_ANALYSIS.md` — Comprehensive pattern breakdown
- `CLAUDE.md` — Development notes
- `docs/` directory — Architecture documents

