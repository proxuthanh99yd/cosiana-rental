---
tags:
  - database
  - security
  - encryption
  - csrf
  - authorization
aliases:
  - DB Security
  - Security Model
  - Plugin Security
---

# Security Model

This document covers every security control implemented in the Cosiana Rental plugin. The five concern areas are: authentication & authorisation, CSRF protection, SQL injection prevention, data encryption, and output escaping.

## Related

- [[Schema Reference]] — Column types affected by security controls (`tenants.id_number`)
- [[AJAX Endpoints]] — Nonce verification per endpoint
- [[Controllers]] — Form nonce strategy

---

## 1. Authentication & Authorisation

### Admin Pages

Every controller registers its menu page via `add_submenu_page` with a capability check:

```php
add_submenu_page(
    'cosiana-rental',
    __('Contracts', 'cosiana-rental'),
    __('Contracts', 'cosiana-rental'),
    'manage_options',   // required capability
    'cosiana-rental-contracts',
    [$this, 'index']
);
```

WordPress enforces this check before the callback fires. A non-admin user attempting to access the URL directly receives a "You do not have sufficient permissions" error page.

### AJAX Handlers

Every AJAX handler performs **two** independent checks:

```php
// 1. CSRF nonce
check_ajax_referer('cosiana_quick_pay', 'nonce');

// 2. Capability
if (! current_user_can('manage_options')) {
    wp_send_json_error(__('Forbidden', 'cosiana-rental'), 403);
}
```

Both checks are mandatory even for read-only (GET) endpoints.

### Mutation Operations

Before executing any use case that mutates data (create, update, delete, verify, refund), the controller re-asserts the capability:

```php
current_user_can('manage_options') || wp_die(403);
```

---

## 2. CSRF Protection

### Form Submissions

Every HTML form includes a WordPress nonce field:

```php
// In template
wp_nonce_field($this->getNonceAction());
```

Verification in `store()` / `handleUpdate()`:

```php
check_admin_referer($this->getNonceAction());
```

`check_admin_referer()` calls `wp_die()` immediately if verification fails — no further code executes.

### Delete Links

Each delete link embeds a per-entity nonce to prevent CSRF via predictable URLs:

```php
wp_nonce_url(
    admin_url('admin.php?page=cosiana-rental-contracts&action=delete&id=' . $id),
    'delete_contract_' . $id
);
```

Verification in `handleDelete()`:

```php
check_admin_referer('delete_contract_' . $id);
```

### AJAX Endpoints

AJAX handlers use `check_ajax_referer($action, 'nonce')` which reads the nonce from `$_REQUEST['nonce']`. Nonces are injected into JS via `wp_localize_script` (see [[Assets]]).

### `Request` Abstraction

The `Core\Http\Request` class wraps nonce verification in a convenience method:

```php
$request->requireNonce('cosiana_calendar_nonce');
// Equivalent to: check_admin_referer() with wp_die() on failure
```

---

## 3. SQL Injection Prevention

### Prepared Statements

**All** SQL that includes user-supplied values uses `$wpdb->prepare()`:

```php
$wpdb->get_results(
    $wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cosiana_contracts WHERE tenant_id = %d AND status = %s",
        $tenantId,
        $status
    )
);
```

Direct string interpolation into queries is **never** permitted.

### Column Name Sanitisation

Sortable column names come from the query string (`?orderby=`) and cannot use placeholders. They are sanitised with a regex whitelist before use:

```php
$column = preg_replace('/[^a-zA-Z0-9_]/', '', $_GET['orderby'] ?? 'created_at');
```

### ORDER Direction Whitelist

The `ORDER BY` direction is validated against an explicit set:

```php
$direction = in_array(strtoupper($_GET['order'] ?? ''), ['ASC', 'DESC'], true)
    ? strtoupper($_GET['order'])
    : 'DESC';
```

### `AbstractRepository` Query Builder

`AbstractRepository::paginate()` and related helpers always call `$wpdb->prepare()` internally. Repository callers pass typed PHP values — they never construct SQL fragments.

---

## 4. Data Encryption at Rest

### Encrypted Column

`tenants.id_number` stores national ID / passport numbers encrypted with AES-256-CBC.
The column type is `VARBINARY(512)` to store binary ciphertext without charset conversion issues.

### `TenantCrypto` Class

**File:** `includes/Services/TenantCrypto.php`

| Method | Description |
|---|---|
| `encrypt(string $plaintext): string` | Encrypt and return base64-encoded `IV::ciphertext` |
| `decrypt(string $ciphertext): string` | Decode base64, split IV, decrypt, return plaintext |

### Key Derivation

```php
// Key = SHA-256 of WordPress auth salt, truncated to 32 bytes
$key = substr(hash('sha256', wp_salt('auth'), true), 0, 32);
```

Using `wp_salt('auth')` ties the key to the WordPress installation. The key is **not** stored in the database.

### Encryption Details

| Parameter | Value |
|---|---|
| Algorithm | AES-256-CBC |
| Key size | 32 bytes |
| IV size | 16 bytes (random per encryption via `random_bytes(16)`) |
| Storage format | `base64( rawIV . ciphertext )` |
| Column type | `VARBINARY(512)` |

### Threat Model

- Protects against database dump leaking tenant identity numbers
- Does **not** protect against a compromised WordPress installation (attacker can call `wp_salt()`)
- Search on `id_number` is not possible (field is encrypt-only); lookups are by `name` / `phone`

---

## 5. XSS Prevention

### Server-Side Output Escaping

All dynamic values are escaped at the point of output, not at input time:

| Context | Function |
|---|---|
| HTML text content | `esc_html($value)` |
| HTML attribute values | `esc_attr($value)` |
| URLs in `href` / `src` | `esc_url($value)` |
| JavaScript string literals | `esc_js($value)` |
| SQL (via wpdb) | `$wpdb->prepare()` |
| Admin notices | `esc_html()` wrapping message |

Templates must never echo `$variable` directly without escaping.

### JSON Responses

`wp_send_json_success()` and `wp_send_json_error()` call `json_encode()` internally, which escapes `<`, `>`, and `&` by default.

### Client-Side Escaping

When JavaScript inserts dynamic content into the DOM, it must use `window.escHtmlGlobal()` (provided by `shared.js`) instead of assigning to `.innerHTML` without sanitisation:

```js
element.innerHTML = window.escHtmlGlobal(tenantName);
// or preferably:
element.textContent = tenantName;
```

---

## Security Checklist Summary

This checklist applies to every new controller action or AJAX handler:

- [ ] `manage_options` capability check before any output or mutation
- [ ] Nonce verification (`check_admin_referer` or `check_ajax_referer`) as first operation
- [ ] All `$_GET` / `$_POST` / `$_REQUEST` values sanitised (`absint`, `sanitize_text_field`, `sanitize_email`, etc.)
- [ ] All SQL with user data uses `$wpdb->prepare()`
- [ ] All output escaped (`esc_html`, `esc_attr`, `esc_url`)
- [ ] Tenant `id_number` encrypted via `TenantCrypto` before `INSERT`/`UPDATE`
- [ ] Delete operations include per-entity nonce in URL
