# Cosiana Rental: Comprehensive Pattern Analysis

## Executive Summary

This document provides a detailed analysis of existing architectural patterns in the Cosiana Rental system, with focus on:
1. **Quick Pay Flow** — AJAX modal payment within contract/invoice contexts
2. **Invoice Creation** — Both manual creation and automated (deposit) generation
3. **ContractController AJAX Endpoints** — Existing refund patterns
4. **Modal/Form Patterns** — Client-side modal rendering and data flows

All patterns follow a consistent architecture: **Layer-based separation** (Controller → UseCase → Service → Repository) with **transactional guarantees** and **audit logging**.

---

## 1. QUICK PAY FLOW

### 1.1 Data Flow

```
User clicks .cosiana-quick-pay-link (in contract sidebar)
↓
JavaScript: openQuickPayModal(invoiceId, invoiceNo)
↓
AJAX GET to /wp-admin/admin-ajax.php?action=cosiana_invoice_info
  └─ Nonce: cosiana_quick_pay
  └─ InvoiceController::ajaxInvoiceInfo()
↓
Response: { total_amount, paid_amount, deposit_applied, remaining, status }
↓
JavaScript: renderQuickPayModal() — create overlay + form
  ├─ Display: Total, Paid, Deposit Applied, Remaining
  ├─ Input field: payment amount (default: remaining)
  ├─ Select field: payment method (cash | bank_transfer)
  ├─ Buttons: Cancel | Confirm Payment
↓
User enters amount & method, clicks Confirm
↓
JavaScript: submitBtn.disabled = true; submitBtn.textContent = 'Processing...'
↓
AJAX POST to /wp-admin/admin-ajax.php
  ├─ action: cosiana_quick_pay
  ├─ _nonce: cosiana_quick_pay nonce
  ├─ invoice_id, amount, method
  └─ InvoiceController::ajaxQuickPay()
↓
Backend Flow (transactional):
  1. QuickPayManager::handle()
  2. Lock invoice row: findForUpdate($invoiceId)
  3. Validate: status in ['pending', 'partial']
  4. Validate: amount <= remaining balance
  5. Create payment: PaymentService::create()
  6. Verify immediately: PaymentVerifierManager::verifyInternal()
  7. Update invoice status based on total paid
  8. Audit log entry
↓
Response: { success: true, message, payment_id, invoice_status }
↓
JavaScript: Close modal, show success toast, reload page after 800ms
```

### 1.2 Key Files & Methods

**PHP Backend:**
- `InvoiceController::ajaxQuickPay()` (lines 191-224)
- `InvoiceController::ajaxInvoiceInfo()` (lines 229-257)
- `QuickPayManager::handle()` — Creates payment & verifies in single transaction

**JavaScript:**
- `contract.js::initQuickPay()` (lines 165-179) — Set up click handlers
- `contract.js::openQuickPayModal()` (lines 181-197) — Fetch invoice info
- `contract.js::renderQuickPayModal()` (lines 199-313) — Create & show modal, handle form submission

### 1.3 Nonce Registration

In `AppServiceProvider::boot()` (line 246):
```php
'quickPayNonce' => wp_create_nonce('cosiana_quick_pay'),
```

Localized via `cosianaL10n` global variable.

In PHP (InvoiceController):
```php
check_ajax_referer('cosiana_quick_pay', '_nonce');
```

### 1.4 Modal HTML Structure

Generated dynamically in JavaScript:
```html
<div class="cosiana-confirm-overlay">
  <div class="cosiana-confirm-modal cosiana-quick-pay-modal">
    <div class="cosiana-confirm__title">Quick Pay — INV-...</div>
    <div class="cosiana-quick-pay__info">
      <table class="cosiana-quick-pay__table">
        <tr><td>Total Amount</td><td>X VND</td></tr>
        <tr><td>Paid</td><td>X VND</td></tr>
        <tr><td>Deposit Applied</td><td>X VND</td></tr>
        <tr class="cosiana-quick-pay__remaining">
          <td><strong>Remaining</strong></td>
          <td><strong>X VND</strong></td>
        </tr>
      </table>
    </div>
    <div class="cosiana-quick-pay__form">
      <div class="cosiana-quick-pay__field">
        <label>Payment Amount</label>
        <input type="number" class="cosiana-quick-pay__amount" value="[remaining]" min="1" max="[remaining]">
      </div>
      <div class="cosiana-quick-pay__field">
        <label>Payment Method</label>
        <select class="cosiana-quick-pay__method">
          <option value="cash">Cash</option>
          <option value="bank_transfer">Bank Transfer</option>
        </select>
      </div>
    </div>
    <div class="cosiana-confirm__actions">
      <button class="cosiana-confirm__cancel">Cancel</button>
      <button class="cosiana-quick-pay__submit">Confirm Payment</button>
    </div>
  </div>
</div>
```

### 1.5 Error Handling

**AJAX Response Format:**
```php
// Success
wp_send_json_success([
    'message'        => '...',
    'payment_id'     => int,
    'invoice_status' => string,
]);

// Error (ValidationException)
wp_send_json_error(['message' => '...'], 422);

// Error (BusinessException)
wp_send_json_error(['message' => '...'], 422);

// Error (Other)
wp_send_json_error(['message' => '...'], 500);
```

**JavaScript Response Handling:**
```javascript
if (json.success) {
    // Close modal, show success toast, reload
} else {
    // Show error toast, re-enable button
}
```

---

## 2. INVOICE CREATION FLOW

### 2.1 Manual Invoice Creation (Admin Page)

**Trigger:** User navigates to Invoices → Add New

**Flow:**
```
InvoiceController::create() — GET
  ├─ Render form with contract dropdown
  └─ Load: getContractOptions() [active + booking only]

User selects contract & fills form (type, period, amount, due_date)
↓
InvoiceController::store() — POST
  ├─ Validate nonce: cosiana_invoice
  ├─ Extract: contract_id, type, period_start, period_end, total_amount, due_date
  ├─ Call: InvoiceGenerator::create(data)
  │   └─ QuoteCase::transactional()
  │       ├─ InvoiceService::create(data)
  │       │   ├─ Validate data
  │       │   ├─ Check contract status:
  │       │   │   ├─ if type='deposit': must be booking
  │       │   │   └─ else: must be active
  │       │   ├─ Generate invoice_no: INV-YYYYMM-XXXX
  │       │   ├─ Insert into DB with status='pending'
  │       │   └─ Audit log: created
  │       └─ Audit write: created
  └─ Redirect to list with success notice

AJAX Helper: ajaxContractInfo() — Auto-fill form
  ├─ GET /wp-admin/admin-ajax.php?action=cosiana_contract_info
  ├─ Nonce: cosiana_invoice_form
  ├─ Returns: contract_no, rent_amount, start_date, end_date, deposit_amount, status
```

### 2.2 Automatic Deposit Invoice Creation (Contract Creation)

**Trigger:** New contract is created

**Flow:**
```
ContractController::store() — POST
  ├─ Validate & insert contract
  ├─ Call: ContractLifecycleManager::create(data)
  │   └─ UseCase::transactional()
  │       ├─ ContractService::create()
  │       ├─ Generate: contract_no, status='booking'
  │       └─ Create deposit invoice:
  │           └─ InvoiceService::createDepositInvoice()
  │               ├─ Call: InvoiceService::create() with:
  │               │   ├─ type='deposit'
  │               │   ├─ amount = contract['deposit_amount']
  │               │   ├─ period_start = today
  │               │   ├─ period_end = today
  │               │   └─ due_date = today
  │               └─ Auto-generated invoice_no
  └─ Redirect with notice: "Deposit invoice has been generated."
```

### 2.3 Invoice Service Architecture

**InvoiceService::create()**
```
Parameters:
  - contract_id (int)
  - type (string: 'deposit' | 'rent' | 'adjustment')
  - period_start (string: YYYY-MM-DD)
  - period_end (string: YYYY-MM-DD)
  - total_amount (int: VND)
  - due_date (string: YYYY-MM-DD)

Validation Rules:
  - contract_id: required, numeric(min:1)
  - period_start: required
  - period_end: required
  - total_amount: required, numeric(min:1)
  - due_date: required

Business Logic:
  1. Fetch contract, verify exists
  2. Check contract status:
     - if type='deposit' → require status='booking'
     - else → require status='active'
  3. Generate invoice_no:
     - Format: INV-{YYYYMM}-{XXXX}
     - Sequence counter per month
  4. Insert with:
     - status='pending'
     - paid_amount=0
     - deposit_applied_amount=0
     - created_at=now
  5. Audit log

Returns: int (invoice_id)
```

### 2.4 Invoice Update

**InvoiceController::handleUpdate()**
```
Allowed to update (edit form):
  - total_amount
  - due_date
  - period_start
  - period_end

NOT allowed to update:
  - contract_id (read-only)
  - type (read-only)
  - paid_amount (changed only via payments)
  - deposit_applied_amount (changed only via deposits)

Validation:
  - total_amount: required, numeric(min:1)
  - due_date: required
  - period_start: required
  - period_end: required
```

---

## 3. CONTRACT CONTROLLER AJAX ENDPOINTS

### 3.1 Refund AJAX Endpoint

**Registration:** (AppServiceProvider line 206)
```php
add_action('wp_ajax_cosiana_refund', function (): void {
    $controller = $this->container->make(ContractController::class);
    $controller->ajaxRefund();
});
```

**Method:** `ContractController::ajaxRefund()` (lines 484-511)

**Flow:**
```
User clicks .cosiana-refund-link (in contract sidebar)
↓
JavaScript: renderRefundModal(contractId, contractNo, refundable)
  ├─ Display: Available Credit
  ├─ Input: Refund Amount (default: refundable)
  ├─ Select: Refund Method (cash | bank_transfer)
  └─ Buttons: Cancel | Confirm Refund

User enters amount & method, clicks Confirm
↓
AJAX POST:
  ├─ action: cosiana_refund
  ├─ _nonce: cosiana_refund nonce
  ├─ contract_id, amount, method
  └─ Check nonce: cosiana_refund

Backend: RefundManager::handle()
  1. Transaction begin
  2. Fetch contract
  3. Validate: amount > 0
  4. Validate: amount <= refundable_amount
  5. Decrease refundable_amount
  6. Append ledger entry: debit (refund)
  7. Audit log
  8. Transaction commit

Response: { success: true, message, refunded, remaining }
↓
JavaScript: Close modal, show success toast, reload page
```

**Key Code:** (lines 484-511)
```php
public function ajaxRefund(): void
{
    check_ajax_referer('cosiana_refund', '_nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Permission denied.', 'cosiana-rental')], 403);
    }
    
    $contractId = (int) ($_POST['contract_id'] ?? 0);
    $amount = (int) ($_POST['amount'] ?? 0);
    $method = sanitize_text_field($_POST['method'] ?? '');
    
    try {
        $result = $this->refundManager->handle([
            'contract_id' => $contractId,
            'amount'      => $amount,
            'method'      => $method,
        ]);
        
        wp_send_json_success([
            'message'   => __('Refund processed successfully.', 'cosiana-rental'),
            'refunded'  => $result['refunded'],
            'remaining' => $result['remaining'],
        ]);
    } catch (BusinessException $e) {
        wp_send_json_error(['message' => $e->getMessage()], 422);
    }
}
```

### 3.2 Nonce Registration for Refund

(AppServiceProvider line 247)
```php
'refundNonce' => wp_create_nonce('cosiana_refund'),
```

---

## 4. CONTRACT.JS PATTERNS

### 4.1 Initialization Pattern

All major features use `DOMContentLoaded` with function chaining:

```javascript
document.addEventListener('DOMContentLoaded', function() {
    initChangeUnitCalculator();
    initFormValidation();
    initQuickPay();
    initRefund();
    initContractDuration();
});
```

Each init function:
1. Finds target element (getElementById or querySelectorAll)
2. Returns early if not found (nil-safe pattern)
3. Sets up event listeners
4. Initializes state

### 4.2 Modal Rendering Pattern

```javascript
function renderXxxModal(data, l10n) {
    // Create elements
    var overlay = document.createElement('div');
    overlay.className = 'cosiana-confirm-overlay';
    
    var modal = document.createElement('div');
    modal.className = 'cosiana-confirm-modal cosiana-xxx-modal';
    modal.innerHTML = '...'; // Dynamically built HTML
    
    overlay.appendChild(modal);
    document.body.appendChild(overlay);
    
    // Add open animation
    requestAnimationFrame(function() {
        overlay.classList.add('cosiana-confirm-overlay--open');
    });
    
    // Save focused element for restoration
    var focusedBefore = document.activeElement;
    
    // Define close function
    function close() {
        overlay.classList.remove('cosiana-confirm-overlay--open');
        setTimeout(function() {
            if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
            if (focusedBefore && focusedBefore.focus) focusedBefore.focus();
        }, 200);
        document.removeEventListener('keydown', onKey);
    }
    
    // Keyboard support (Escape)
    function onKey(e) {
        if (e.key === 'Escape') close();
    }
    document.addEventListener('keydown', onKey);
    
    // Click outside to close
    overlay.addEventListener('click', function(e) {
        if (e.target === overlay) close();
    });
    
    // Cancel button
    modal.querySelector('.cosiana-confirm__cancel').addEventListener('click', close);
    
    // Submit button — validate & AJAX
    var submitBtn = modal.querySelector('.cosiana-xxx__submit');
    submitBtn.addEventListener('click', function() {
        // Validate inputs
        var value = inputElement.value;
        if (invalidCondition) {
            cosianaToast('Error message', 'error');
            return;
        }
        
        // Disable button during request
        submitBtn.disabled = true;
        submitBtn.textContent = l10n.processing || 'Processing...';
        
        // Build FormData
        var formData = new FormData();
        formData.append('action', 'cosiana_xxx');
        formData.append('_nonce', l10n.xxxNonce || '');
        formData.append('field1', value1);
        formData.append('field2', value2);
        
        // AJAX request
        fetch(l10n.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: formData,
        })
        .then(function(res) { return res.json(); })
        .then(function(json) {
            if (json.success) {
                close();
                cosianaToast(json.data.message || l10n.xxxSuccess, 'success');
                setTimeout(function() { window.location.reload(); }, 800);
            } else {
                // Re-enable button
                submitBtn.disabled = false;
                submitBtn.textContent = l10n.xxxConfirm || 'Confirm';
                cosianaToast(json.data && json.data.message ? json.data.message : 'Error', 'error');
            }
        })
        .catch(function() {
            submitBtn.disabled = false;
            submitBtn.textContent = l10n.xxxConfirm || 'Confirm';
            cosianaToast('Network error.', 'error');
        });
    });
    
    // Focus first input
    inputElement.focus();
}
```

### 4.3 Toast & Confirm Pattern (shared.js)

**Toast Notifications:**
```javascript
cosianaToast(message, type) // type: 'success' | 'error'
  ├─ Create container if not exists
  ├─ Create toast element
  ├─ Set icon based on type
  ├─ Add close button
  ├─ Animate: add 'cosiana-toast--visible'
  ├─ Auto-dismiss after 5 seconds
  └─ Fade out animation: 'cosiana-toast--exit'
```

**Confirm Modal:**
```javascript
cosianaConfirm(opts)
  ├─ opts.title
  ├─ opts.message
  ├─ opts.confirmText
  ├─ opts.cancelText
  ├─ opts.confirmClass (CSS class, default 'cosiana-btn--primary')
  └─ opts.onConfirm (callback function)
  
  Creates overlay + modal, handles:
    - Escape key to close
    - Click outside to close
    - Cancel button → close
    - OK button → close + onConfirm()
```

### 4.4 Localization Pattern

Global `cosianaL10n` object (set by AppServiceProvider):
```javascript
var l10n = (typeof cosianaL10n !== 'undefined') ? cosianaL10n : {};

// Use with fallback:
var msg = l10n.quickPayTitle || 'Quick Pay';
```

Key l10n strings in AppServiceProvider (lines 237-291):
- UI labels (Quick Pay, Refund, etc.)
- Button text (Confirm Payment, Confirm Refund, etc.)
- Error messages
- Success messages
- Validation messages
- AJAX action names & nonces

### 4.5 Change Unit Calculator

```javascript
initChangeUnitCalculator()
  ├─ Watch: new_rent input
  ├─ Watch: effective_date input
  ├─ Calculate: price difference (new - current)
  ├─ Calculate: prorated amount based on remaining days
  ├─ Display: 
  │   ├─ Price diff (color: red/green/gray)
  │   ├─ Remaining days
  │   ├─ Period
  │   └─ Prorated amount
  └─ Update on any input change
```

### 4.6 Contract Duration Calculator

```javascript
initContractDuration()
  ├─ Watch: end_date input (start is read-only in edit mode)
  ├─ Calculate: months + days between start and end
  ├─ Display: "X tháng Y ngày" in #cosiana-contract-duration badge
  └─ Handle edge cases: invalid dates, end <= start
```

### 4.7 Form Validation Pattern

```javascript
form.addEventListener('submit', function(e) {
    var errors = [];
    
    // Validate each field
    if (!field1.value) {
        errors.push(l10n.field1Error || 'Error message');
    }
    
    if (errors.length > 0) {
        e.preventDefault();
        cosianaToast(errors.join('\n'), 'error');
    }
});
```

---

## 5. SHARED.JS PATTERNS

### 5.1 Auto-Confirm Handlers

**Delete Links:**
```javascript
document.querySelectorAll('.cosiana-delete-link, a[href*="action=delete"]')
  └─ On click: cosianaConfirm({
       title: 'Confirm Delete',
       message: '...',
       confirmText: 'Delete',
       confirmClass: 'cosiana-btn--danger',
       onConfirm: function() { window.location.href = href; }
     })
```

**Terminate Links:**
```javascript
document.querySelectorAll('a[href*="action=terminate"]')
  └─ On click: cosianaConfirm({
       title: 'Confirm Terminate',
       message: '...',
       confirmText: 'Terminate',
       confirmClass: 'cosiana-btn--danger',
       onConfirm: function() { window.location.href = href; }
     })
```

### 5.2 HTML Escaping

```javascript
function escHtmlGlobal(s) {
    var d = document.createElement('div');
    d.appendChild(document.createTextNode(s || ''));
    return d.innerHTML;
}
```

Used in all modal/toast generation to prevent XSS.

---

## 6. APP SERVICE PROVIDER PATTERNS

### 6.1 AJAX Hook Registration

Pattern for all AJAX handlers:
```php
add_action('wp_ajax_' . $action, function (): void {
    $controller = $this->container->make(ControllerClass::class);
    $controller->ajaxMethodName();
});
```

**Examples:**
- `wp_ajax_cosiana_quick_pay` → InvoiceController::ajaxQuickPay()
- `wp_ajax_cosiana_invoice_info` → InvoiceController::ajaxInvoiceInfo()
- `wp_ajax_cosiana_refund` → ContractController::ajaxRefund()

### 6.2 Nonce Creation

All nonces created in `wp_localize_script()`:
```php
wp_localize_script('cosiana-shared', 'cosianaL10n', [
    'quickPayNonce'    => wp_create_nonce('cosiana_quick_pay'),
    'refundNonce'      => wp_create_nonce('cosiana_refund'),
    'invoiceFormNonce' => wp_create_nonce('cosiana_invoice_form'),
    'ajaxUrl'          => admin_url('admin-ajax.php'),
    // ... UI strings ...
]);
```

JavaScript accesses via global: `cosianaL10n.quickPayNonce`

### 6.3 Asset Enqueue Pattern

```php
// Shared on all plugin pages
wp_enqueue_script('cosiana-shared', $url . 'assets/js/shared.js', [], $ver, true);

// Conditional enqueue (contract + invoice pages)
if (strpos($screenId, '_page_cosiana-rental-contracts') !== false
    || strpos($screenId, '_page_cosiana-rental-invoices') !== false
) {
    wp_enqueue_style('cosiana-contract', $url . 'assets/css/contract.css', ['cosiana-shared'], $ver);
    wp_enqueue_script('cosiana-contract', $url . 'assets/js/contract.js', ['cosiana-shared'], $ver, true);
}
```

---

## 7. KEY PATTERNS SUMMARY

### 7.1 Transactional Pattern

All critical operations use `UseCase::transactional()`:
```php
public function handle(array $data): array {
    return $this->transactional(function () use ($data): array {
        // 1. Validate & lock rows
        // 2. Perform operations
        // 3. Return result
    });
}
```

Ensures ACID properties and concurrent safety (row-level locks with SELECT … FOR UPDATE).

### 7.2 Audit Logging Pattern

Every state change logged:
```php
$this->auditWrite('action', 'entity_type', $entityId, $before, $after);
```

Examples:
- `('created', 'invoice', $id, null, $insertData)`
- `('verified', 'payment', $id, $payment, null)`
- `('refund', 'contract', $contractId, ['refundable_before' => $x], ['refunded' => $y])`

### 7.3 Nonce Validation Pattern

```php
// In AJAX handler
check_ajax_referer('cosiana_quick_pay', '_nonce');

// In form handler
$request->requireNonce($this->getNonceAction());

// In URL
wp_nonce_url($url, $action);
```

### 7.4 Error Response Pattern

```php
// Success
wp_send_json_success(['message' => '...', 'data' => [...]], 200);

// Validation error
wp_send_json_error(['message' => '...'], 422);

// Business error
wp_send_json_error(['message' => '...'], 422);

// Permission error
wp_send_json_error(['message' => '...'], 403);

// Unknown error
wp_send_json_error(['message' => '...'], 500);
```

### 7.5 Modal Pattern Components

All modals share:
1. **Overlay**: Click outside to close
2. **Keyboard**: Escape to close
3. **Focus Management**: Save & restore focus
4. **Animation**: requestAnimationFrame for smooth open/close
5. **Form Validation**: Client-side before AJAX
6. **Loading State**: Disable button, change text
7. **Toast Notifications**: Success/error feedback
8. **Page Reload**: After 800ms on success

---

## 8. ENTITY RELATIONSHIPS

### 8.1 Contract → Invoice → Payment

```
Contract (active | booking | terminated | expired)
  └─ Invoices:
      ├─ Type: deposit (booking contracts only)
      ├─ Type: rent (active contracts only)
      ├─ Type: adjustment (active contracts only)
      └─ Status: pending → (partial) → paid | overdue | voided
          └─ Payments:
              ├─ Method: cash | bank_transfer
              ├─ Status: pending → verified
              └─ Amount → Invoice.paid_amount (sum)
```

### 8.2 Financial Tracking

On contract edit page:
- **Total Invoiced**: Sum of all invoice total_amount
- **Cash Received**: Sum of verified payment amounts
- **Deposit Applied**: Sum of deposit_applied_amount across invoices
- **Balance**: Total Invoiced - Cash Received - Deposit Applied
- **Refundable Amount**: Credit available to tenant (for refunds)

---

## 9. DATA FLOW DIAGRAMS

### 9.1 Quick Pay Flow

```
┌─────────────────────┐
│ Contract Edit Page  │
│ (Financial Summary) │
└──────────┬──────────┘
           │
           │ User clicks "Pay"
           │ (on invoice in table)
           │
           ▼
┌──────────────────────────┐
│ openQuickPayModal()      │
│ - Fetch invoice info     │
│ - Display: remaining amt │
│ - Show: form for amount  │
└──────────┬───────────────┘
           │
           │ User enters amount
           │ & method, clicks OK
           │
           ▼
┌──────────────────────────────────┐
│ AJAX POST cosiana_quick_pay      │
│ - invoice_id, amount, method     │
│ - Nonce: cosiana_quick_pay       │
└──────────┬───────────────────────┘
           │
           ▼ [Server-side Transaction]
┌──────────────────────────────────┐
│ QuickPayManager::handle()        │
│ 1. Lock invoice (FOR UPDATE)     │
│ 2. Validate payable status       │
│ 3. Validate amount <= remaining  │
│ 4. Create payment record         │
│ 5. Verify payment immediately   │
│ 6. Update invoice paid_amount    │
│ 7. Update invoice status         │
│ 8. Audit log                     │
│ 9. Return: payment_id, status    │
└──────────┬───────────────────────┘
           │
           ▼
┌──────────────────────────────────┐
│ Response Success                 │
│ - Close modal                    │
│ - Show success toast             │
│ - Reload page (800ms)            │
└──────────────────────────────────┘
```

### 9.2 Invoice Creation Flow

```
┌─────────────────────────────┐
│ Invoices List Page          │
│ Click "Add New Invoice"      │
└────────────┬────────────────┘
             │
             ▼
┌──────────────────────────────────┐
│ InvoiceController::create()      │
│ GET - Render form                │
│ - Load contract dropdown         │
│ - Only active + booking          │
└────────────┬─────────────────────┘
             │
             │ User selects contract
             │ Fills: type, period, amount, due_date
             │
             ▼
┌──────────────────────────────────┐
│ InvoiceController::store()       │
│ POST - Validate & save           │
│ - Check nonce                    │
│ - Validate all fields            │
│ - Check contract status          │
│ - Generate invoice_no            │
└────────────┬─────────────────────┘
             │
             ▼ [Server-side Transaction]
┌──────────────────────────────────┐
│ InvoiceGenerator::create()       │
│ InvoiceService::create()         │
│ 1. Validate data                 │
│ 2. Check contract exists         │
│ 3. Verify contract status rule   │
│ 4. Generate invoice_no           │
│ 5. Insert invoice record         │
│ 6. Audit log: created            │
│ 7. Return invoice_id             │
└────────────┬─────────────────────┘
             │
             ▼
┌──────────────────────────────────┐
│ Redirect to list                 │
│ Show: "Invoice created..."       │
└──────────────────────────────────┘
```

### 9.3 Refund Flow

```
┌──────────────────────────────┐
│ Contract Edit Page           │
│ (if refundable_amount > 0)   │
│ "Refund (X VND)" button      │
└────────────┬─────────────────┘
             │
             │ User clicks refund link
             │
             ▼
┌──────────────────────────────┐
│ renderRefundModal()          │
│ - Display available credit   │
│ - Show amount input          │
│ - Show method select         │
└────────────┬─────────────────┘
             │
             │ User enters amount
             │ & method, clicks OK
             │
             ▼
┌──────────────────────────────────┐
│ AJAX POST cosiana_refund         │
│ - contract_id, amount, method    │
│ - Nonce: cosiana_refund          │
└────────────┬─────────────────────┘
             │
             ▼ [Server-side Transaction]
┌────────────────────────────────────┐
│ RefundManager::handle()            │
│ 1. Fetch contract                  │
│ 2. Validate: amount > 0            │
│ 3. Validate: amount <= refundable  │
│ 4. Decrease refundable_amount      │
│ 5. Append ledger debit entry       │
│ 6. Audit log: refund               │
│ 7. Return: refunded, remaining     │
└────────────┬──────────────────────┘
             │
             ▼
┌────────────────────────────────────┐
│ Response Success                   │
│ - Close modal                      │
│ - Show success toast               │
│ - Reload page (800ms)              │
└────────────────────────────────────┘
```

---

## 10. SUMMARY TABLE

| Aspect | Quick Pay | Refund | Invoice Creation |
|--------|-----------|--------|------------------|
| **Trigger** | Click pay link on invoice | Click refund link on contract | Form submission |
| **Nonce Action** | cosiana_quick_pay | cosiana_refund | cosiana_invoice |
| **AJAX Action** | cosiana_quick_pay | cosiana_refund | None (form POST) |
| **Controller Method** | InvoiceController::ajaxQuickPay() | ContractController::ajaxRefund() | InvoiceController::store() |
| **UseCase** | QuickPayManager::handle() | RefundManager::handle() | InvoiceGenerator::create() |
| **Transactional** | Yes | Yes | Yes |
| **Row Locking** | Yes (invoice) | No | No |
| **Modal Generated** | JavaScript | JavaScript | Server-side form |
| **Success Action** | Reload page | Reload page | Redirect to list |
| **Audit Logged** | Yes (quick_pay action) | Yes (refund action) | Yes (created action) |

---

## 11. IMPORTANT NOTES FOR IMPLEMENTATION

### 11.1 Naming Conventions

- **AJAX Actions**: `cosiana_[feature]` (e.g., `cosiana_quick_pay`)
- **Nonce Actions**: `cosiana_[feature]` (e.g., `cosiana_quick_pay`)
- **CSS Classes**: `cosiana-[feature]__[element]` (BEM pattern)
- **JavaScript Functions**: `init[Feature]()`, `on[Event]()`
- **Database**: Snake case (e.g., `paid_amount`, `invoice_id`)

### 11.2 Error Messages

Always provide user-friendly messages:
- Validation: "Please enter a valid [field]."
- Business Logic: Specific reason (e.g., "Invoice is already paid.")
- Network: "Network error. Please try again."
- Permission: "Permission denied."

### 11.3 Localization Keys

Add all user-facing strings to `cosianaL10n` in AppServiceProvider.

### 11.4 Form Validation

- **Server-side**: Always validate in Service/UseCase
- **Client-side**: Duplicate validation for better UX (toast messages)

### 11.5 Transactions

Always wrap multi-step operations in `UseCase::transactional()` to ensure atomicity.

### 11.6 Audit Logging

Log all state changes with 'before' and 'after' data for compliance & debugging.

