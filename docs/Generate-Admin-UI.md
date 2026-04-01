You are a senior WordPress developer.

Your task is to generate Admin UI for a custom ERP plugin named "Cosiana Rental".

# CONTEXT

-   This plugin runs inside WordPress (wp-admin)
-   Must follow WordPress UI/UX conventions
-   DO NOT create custom design system
-   MUST reuse WordPress admin styles, layout, and components

---

# UI PRINCIPLES

1. Use WordPress native UI:

    - WP_List_Table for listing pages
    - standard form-table for edit/create forms
    - button classes: button, button-primary, button-secondary
    - notices: notice notice-success / error

2. Layout:

    - Wrap everything inside:
          <div class="wrap">
    - Use <h1> for page title
    - Use "Add New" button like WordPress

3. Table:

    - Use WP_List_Table pattern
    - Support:
        - pagination
        - search
        - bulk actions (if needed)
    - Columns must match business data

4. Form:

    - Use <table class="form-table">
    - Use nonce fields
    - Use name attributes compatible with PHP $\_POST

5. Actions:
    - Row actions:
        - Edit
        - Delete (soft delete)
        - View
    - Top actions:
        - Add New
        - Filters

---

# ARCHITECTURE RULE (VERY IMPORTANT)

-   UI MUST NOT call database directly
-   UI MUST NOT contain business logic
-   UI submits data to Controller
-   Controller calls UseCase

---

# PAGE TO BUILD

## Page: Contract Detail

### Sections:

1. Contract Info

    - Contract No
    - Tenant
    - Unit
    - Date range
    - Status

2. Actions (IMPORTANT)

Render buttons:

-   Upgrade Room
-   Downgrade Room
-   Transfer Room

These actions should:

-   Open a modal OR redirect to a form page
-   Submit to controller endpoint

---

# UPGRADE / DOWNGRADE / TRANSFER FORM

## Fields:

-   New Unit (select dropdown)
-   Effective Date (date picker)
-   Note (textarea)

## Validation:

-   Required: unit_id, effective_date
-   Date must be >= today

---

# SUBMIT FLOW

Form submits to:

POST admin.php?page=cosiana-rental-contracts&action=change_unit

---

# EXPECTED BEHAVIOR

-   UI only collects data
-   Controller will call:
    ContractChangeUnitManager

---

# OUTPUT FORMAT

Generate:

1. PHP file for admin page (WordPress style)
2. HTML structure using WP conventions
3. Example WP_List_Table for listing (if needed)
4. Form markup
5. No inline SQL
6. No business logic

---

# IMPORTANT

-   Follow WordPress coding style
-   Escape output (esc_html, esc_attr)
-   Use nonce verification
-   Use current_user_can()

---

# GOAL

Produce clean, production-ready WordPress admin UI
that integrates seamlessly with wp-admin.

Generate a WordPress admin list table for Contracts.

Requirements:

-   Extend WP_List_Table
-   Columns:

    -   Contract No
    -   Tenant
    -   Unit
    -   Start Date
    -   End Date
    -   Status
    -   Balance

-   Features:

    -   Pagination
    -   Search by contract no / tenant
    -   Row actions:
        -   View
        -   Edit
        -   Upgrade / Downgrade / Transfer

-   Data is injected via constructor (DO NOT query DB inside UI)

-   Render inside:
    <div class="wrap">

-   Include "Add New Contract" button

-   Follow WordPress admin UI exactly

Create a WordPress admin modal for "Transfer Room".

Requirements:

-   Use WordPress admin styling (no external UI lib)
-   Use hidden div + JS toggle OR wp.dialog (if needed)

Fields:

-   Select: New Unit
-   Date: Effective Date
-   Textarea: Note

Buttons:

-   Submit (button-primary)
-   Cancel

Form submits via POST to admin.php

Do NOT use React or external frameworks.
Use vanilla JS or jQuery (WordPress bundled).
