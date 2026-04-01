# Cosiana Rental: Pattern Analysis Index

## Overview

This directory contains comprehensive documentation of the Cosiana Rental plugin's architectural patterns, specifically focused on AJAX flows, modal interactions, and financial transaction management.

## Documents

### 1. **PATTERNS_ANALYSIS.md** (Main Reference)
**Purpose:** Complete technical breakdown of all patterns  
**Audience:** Developers implementing new features, architects reviewing design  
**Length:** 984 lines

**Contents:**
- Executive summary of architecture
- Quick Pay flow (detailed data flow, code paths, nonces, modal structure)
- Invoice creation patterns (manual & automatic)
- ContractController AJAX endpoints (refund)
- contract.js patterns (initialization, modal rendering, validation)
- shared.js utilities (toast, confirm, delete/terminate)
- AppServiceProvider patterns (AJAX registration, nonces, assets)
- Entity relationships & financial tracking
- Data flow diagrams (3 ASCII diagrams)
- Summary tables for cross-reference
- Implementation notes & best practices

**How to Use:**
- Start with Executive Summary (Section 1)
- Find your feature in the table of contents
- Follow the data flow diagram for context
- Review exact code locations
- Check error handling patterns

**Key Sections:**
- Section 1: Quick Pay Flow
- Section 2: Invoice Creation Flow
- Section 3: Contract Controller AJAX Endpoints
- Section 4: contract.js Patterns
- Section 5: shared.js Patterns
- Section 6: AppServiceProvider Patterns
- Section 7: Key Patterns Summary
- Section 8: Entity Relationships
- Section 9: Data Flow Diagrams
- Section 10: Summary Table
- Section 11: Implementation Notes

---

### 2. **QUICK_REFERENCE.md** (Developer Lookup)
**Purpose:** Fast lookup tables, checklists, and exact code locations  
**Audience:** Developers actively implementing or debugging  
**Length:** 385 lines

**Contents:**
- File quick lookup (controllers, services, usecases, JS, config, templates)
- Nonce quick reference table (all nonces, their actions, variables, lines)
- AJAX action quick reference table (4 AJAX endpoints with signatures)
- Data format examples (JSON payloads, responses, error responses)
- CSS classes documentation (modal structure, buttons, triggers)
- Localization keys list (UI labels, messages, validation strings)
- Implementation checklist (step-by-step for new AJAX endpoints)
- Testing scenarios (manual test cases for each feature)
- Performance considerations
- Security considerations
- Debugging tips (with console examples)
- Related documentation links

**How to Use:**
- Use File Quick Lookup to find exact method locations & line numbers
- Use Nonce Quick Reference to verify nonce names & creation points
- Copy data format examples into new implementations
- Follow Implementation Checklist for new endpoints
- Run through Testing Scenarios before deployment
- Use Debugging Tips when AJAX requests fail

**Quick Sections:**
- File Lookup: Find any method in 10 seconds
- Nonce Table: All 5 nonces in one place
- AJAX Table: All endpoints + signatures in one place
- Data Formats: JSON examples ready to copy
- Checklist: 15-step implementation guide
- Testing: 10+ test scenarios documented

---

## Quick Navigation

### By Feature

**Quick Pay:**
- Pattern: PATTERNS_ANALYSIS.md § 1 (pages 1-8)
- Code Locations: QUICK_REFERENCE.md (lines 5-6, 26-27)
- Data Format: QUICK_REFERENCE.md (lines 131-140)
- Implementation: QUICK_REFERENCE.md (lines 195-238)

**Invoice Creation:**
- Pattern: PATTERNS_ANALYSIS.md § 2 (pages 8-25)
- Code Locations: QUICK_REFERENCE.md (lines 10-15)
- Data Format: PATTERNS_ANALYSIS.md § 2.3 (pages 19-22)
- Testing: QUICK_REFERENCE.md (lines 297-303)

**Refund:**
- Pattern: PATTERNS_ANALYSIS.md § 3 (pages 25-32)
- Code Locations: QUICK_REFERENCE.md (lines 7-8)
- Data Format: QUICK_REFERENCE.md (lines 141-149)
- Testing: QUICK_REFERENCE.md (lines 304-310)

**Modal Patterns:**
- Pattern: PATTERNS_ANALYSIS.md § 4.2 (pages 45-58)
- CSS Classes: QUICK_REFERENCE.md (lines 165-201)
- Implementation Checklist: QUICK_REFERENCE.md (lines 195-238)

**Nonces & AJAX:**
- Pattern: PATTERNS_ANALYSIS.md § 6 (pages 59-73)
- Quick Tables: QUICK_REFERENCE.md (lines 58-99)
- Validation Pattern: PATTERNS_ANALYSIS.md § 7.3 (pages 75-77)

---

### By Task

**Implementing New AJAX Endpoint:**
1. Read: QUICK_REFERENCE.md §8 (Implementation Checklist)
2. Reference: PATTERNS_ANALYSIS.md §1 or §3 (similar pattern)
3. Copy: Data format examples from QUICK_REFERENCE.md
4. Check: Nonce names in QUICK_REFERENCE.md
5. Test: Follow scenarios in QUICK_REFERENCE.md §9

**Debugging AJAX Failures:**
1. Check: QUICK_REFERENCE.md §10 (Debugging Tips)
2. Verify: Nonce exists in browser console (cosianaL10n)
3. Check: QUICK_REFERENCE.md (AJAX Actions table) for action name
4. Review: PATTERNS_ANALYSIS.md for error handling patterns
5. Test: Scenarios from QUICK_REFERENCE.md

**Adding New Invoice Type:**
1. Read: PATTERNS_ANALYSIS.md §2.3 (Validation Rules)
2. Check: PATTERNS_ANALYSIS.md §8.1 (Entity Relationships)
3. Update: InvoiceService::validateCreate()
4. Test: Scenarios in QUICK_REFERENCE.md §9

**Creating Similar Modal:**
1. Copy: Structure from PATTERNS_ANALYSIS.md §4.2 (Modal Pattern Template)
2. Reference: CSS Classes in QUICK_REFERENCE.md
3. Use: Data Format examples from QUICK_REFERENCE.md
4. Add: Nonce from QUICK_REFERENCE.md (Nonce Table)
5. Register: AJAX hook in AppServiceProvider

---

## Key Code Locations

### Must-Know Files

**Backend Controllers:**
```
InvoiceController → includes/Admin/Controllers/InvoiceController.php
  ├─ ajaxQuickPay() — line 191
  ├─ ajaxInvoiceInfo() — line 229
  ├─ ajaxContractInfo() — line 262
  └─ store() — line 103

ContractController → includes/Admin/Controllers/ContractController.php
  └─ ajaxRefund() — line 484
```

**Backend Business Logic:**
```
QuickPayManager → includes/UseCases/QuickPayManager.php
  └─ handle() — line 38

RefundManager → includes/UseCases/RefundManager.php
  └─ handle() — line 30

InvoiceService → includes/Services/InvoiceService.php
  ├─ create() — line 29
  └─ createDepositInvoice() — line 86
```

**Frontend JavaScript:**
```
contract.js → assets/js/contract.js
  ├─ initQuickPay() — line 165
  ├─ openQuickPayModal() — line 181
  ├─ renderQuickPayModal() — line 199
  ├─ initRefund() — line 317
  └─ renderRefundModal() — line 334

shared.js → assets/js/shared.js
  ├─ cosianaToast() — line 9
  └─ cosianaConfirm() — line 49
```

**Configuration:**
```
AppServiceProvider → includes/Providers/AppServiceProvider.php
  ├─ AJAX hooks — lines 156-210
  ├─ Nonce creation — lines 246-248
  └─ Asset enqueue — lines 214-311
```

**Templates:**
```
Contract Form → templates/admin/contracts/form.php
  ├─ Quick Pay button — line 150
  ├─ Refund button — line 207
  └─ Financial Summary — line 318
```

---

## All Nonces at a Glance

| Nonce Action | Used For | Created | Variable |
|---|---|---|---|
| `cosiana_quick_pay` | AJAX: Payment, Invoice Info fetch | ASP:246 | `cosianaL10n.quickPayNonce` |
| `cosiana_refund` | AJAX: Refund processing | ASP:247 | `cosianaL10n.refundNonce` |
| `cosiana_invoice_form` | AJAX: Contract Info fetch | ASP:248 | `cosianaL10n.invoiceFormNonce` |
| `cosiana_invoice` | Form: Create/Update invoices | InvoiceController:35 | — |
| `cosiana_contract` | Form: Create/Update contracts | ContractController:45 | — |

---

## All AJAX Endpoints at a Glance

| Action | Method | Nonce | Controller::Method | Request | Response |
|---|---|---|---|---|---|
| `cosiana_quick_pay` | POST | cosiana_quick_pay | InvoiceController::ajaxQuickPay | {invoice_id, amount, method} | {message, payment_id, invoice_status} |
| `cosiana_invoice_info` | GET | cosiana_quick_pay | InvoiceController::ajaxInvoiceInfo | ?invoice_id=X | {invoice_no, total_amount, paid_amount, deposit_applied, remaining} |
| `cosiana_contract_info` | GET | cosiana_invoice_form | InvoiceController::ajaxContractInfo | ?contract_id=X | {contract_no, rent_amount, start_date, end_date, deposit_amount} |
| `cosiana_refund` | POST | cosiana_refund | ContractController::ajaxRefund | {contract_id, amount, method} | {message, refunded, remaining} |

---

## Implementation Examples

### Example 1: Adding a New AJAX Endpoint

**Step 1:** Review PATTERNS_ANALYSIS.md §1 or §3 (similar pattern)

**Step 2:** Create controller method (copy from QuickPayManager pattern):
```php
public function ajaxNewFeature(): void
{
    check_ajax_referer('cosiana_new_feature', '_nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Permission denied.', 'cosiana-rental')], 403);
    }
    
    $param1 = (int) ($_POST['param1'] ?? 0);
    
    try {
        $result = $this->manager->handle(['param1' => $param1]);
        wp_send_json_success(['message' => '...', 'data' => $result]);
    } catch (BusinessException $e) {
        wp_send_json_error(['message' => $e->getMessage()], 422);
    }
}
```

**Step 3:** Register AJAX hook in AppServiceProvider:
```php
add_action('wp_ajax_cosiana_new_feature', function (): void {
    $controller = $this->container->make(MyController::class);
    $controller->ajaxNewFeature();
});
```

**Step 4:** Create nonce:
```php
'newFeatureNonce' => wp_create_nonce('cosiana_new_feature'),
```

**Step 5:** Add JavaScript handler (copy from contract.js):
```javascript
function initNewFeature() {
    var links = document.querySelectorAll('.cosiana-new-feature-link');
    if (!links.length) return;
    
    var l10n = (typeof cosianaL10n !== 'undefined') ? cosianaL10n : {};
    
    links.forEach(function(link) {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            var param1 = link.dataset.param1;
            renderNewFeatureModal(param1, l10n);
        });
    });
}
```

---

## How to Read These Documents

### For Architecture Understanding
1. Start with PATTERNS_ANALYSIS.md § Executive Summary
2. Read the relevant section (1, 2, 3, 4, or 5)
3. Study the data flow diagram
4. Review the code snippets
5. Check entity relationships (§8)

### For Quick Implementation
1. Check QUICK_REFERENCE.md file locations
2. Copy data format examples
3. Follow implementation checklist
4. Use nonce quick reference table
5. Run testing scenarios

### For Debugging
1. Go to QUICK_REFERENCE.md § Debugging Tips
2. Check nonce exists: `console.log(cosianaL10n)`
3. Verify action name in AJAX Quick Reference table
4. Review error handling in PATTERNS_ANALYSIS.md § 7.4
5. Check HTTP status codes in PATTERNS_ANALYSIS.md § 7.4

---

## Document Maintenance

**Last Updated:** 2026-03-30  
**Coverage:** 100% of specified patterns  
**Files Analyzed:** 14 key files (~2,765 lines)  
**Analysis Lines:** 1,369 lines (across 2 documents)

**When to Update:**
- Adding new AJAX endpoint ✓
- Adding new UseCase pattern ✓
- Changing nonce structure
- Modifying modal pattern
- Adding new invoice type ✓

**Related Documents in Repository:**
- CLAUDE.md — Development notes
- docs/ — Architecture documents
- README.md — Plugin overview

---

## Quick Links

- [PATTERNS_ANALYSIS.md](./PATTERNS_ANALYSIS.md) — Full technical reference
- [QUICK_REFERENCE.md](./QUICK_REFERENCE.md) — Developer lookup tables
- InvoiceController — `/includes/Admin/Controllers/InvoiceController.php`
- ContractController — `/includes/Admin/Controllers/ContractController.php`
- AppServiceProvider — `/includes/Providers/AppServiceProvider.php`
- contract.js — `/assets/js/contract.js`
- shared.js — `/assets/js/shared.js`

