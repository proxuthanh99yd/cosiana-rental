---
tags:
  - presentation
  - controllers
  - admin-ui
  - wordpress
aliases:
  - Admin Controllers
  - Controller Layer
---

# Controllers

All admin controllers live in `includes/Admin/Controllers/` and extend `AbstractController`.

## Related

- [[AJAX Endpoints]] — AJAX handlers wired in `AppServiceProvider`
- [[Assets]] — CSS/JS loaded per controller slug
- [[05-Database/Schema Reference]] — Tables each controller reads/writes

---

## AbstractController

**File:** `includes/Admin/Controllers/AbstractController.php`

Every controller must implement three abstract methods:

```php
abstract protected function getSlug(): string;
abstract protected function getNonceAction(): string;
abstract protected function getEntityLabel(): string;
```

### Request Lifecycle

```
WordPress admin_menu hook
  └─ index(Request $request)
       └─ match($_GET['action'])
            ├─ 'new'    → create()
            ├─ 'edit'   → edit()
            ├─ 'delete' → handleDelete()
            └─ default  → listItems()
```

### Core Methods

| Method | Signature | Responsibility |
|---|---|---|
| `index` | `index(Request): void` | Entry point; dispatches to action methods via `match` on `?action=` |
| `listItems` | `listItems(): void` | Instantiates the corresponding `WP_List_Table` subclass, calls `prepare_items()`, renders list template |
| `create` | `create(): void` | `GET` → render empty form; `POST` → delegate to `store()` |
| `edit` | `edit(): void` | `GET` → render pre-filled form; `POST` → delegate to `handleUpdate()` |
| `store` | `store(): void` | Verify nonce → invoke `UseCase::create()` → `redirect()` on success |
| `handleUpdate` | `handleUpdate(): void` | Verify nonce → invoke `UseCase::update()` → `redirect()` on success |
| `handleDelete` | `handleDelete(): void` | Verify per-entity nonce → invoke `performDelete()` → `redirect()` |
| `render` | `render(string $template, array $data): void` | `extract($data)` then `include` the PHP template from `templates/admin/` |
| `addNotice` | `addNotice(string $type, string $msg): void` | Stores a transient (`set_transient`) with 30-second TTL; rendered by `notices.php` component |
| `redirect` | `redirect(string $url): void` | Calls `wp_safe_redirect()`; falls back to a JS `location.href` if headers already sent |

### Error Handling Pattern

```php
try {
    $this->useCase->execute($data);
    $this->redirect($this->listUrl());
} catch (ValidationException $e) {
    // Re-render form preserving user input + inline field errors
    $this->render('form', [
        'errors' => $e->getErrors(),
        'input'  => $data,
    ]);
} catch (BusinessException $e) {
    $this->addNotice('error', $e->getMessage());
    $this->redirect($this->listUrl());
}
```

> `ValidationException` keeps the user on the form so they can correct field-level errors.
> `BusinessException` (domain rule violations) redirects with a dismissible admin notice.

---

## Controller Registry

| Controller | Slug | Special Actions / Notes |
|---|---|---|
| `DashboardController` | `cosiana-rental` | Unit occupancy stats, revenue chart (last 12 months), expiring-contract widget |
| `BookingCalendarController` | `cosiana-rental-booking` | Full calendar view; AJAX inline booking (see [[AJAX Endpoints]]) |
| `PropertyController` | `cosiana-rental-properties` | Standard CRUD only |
| `RoomTypeController` | `cosiana-rental-room-types` | CRUD + property dropdown populated via `PropertyRepository` |
| `UnitController` | `cosiana-rental-units` | CRUD + room-type dropdown; unit code must be unique |
| `TenantController` | `cosiana-rental-tenants` | CRUD; ID number is AES-256-CBC encrypted via `TenantCrypto` before persistence (see [[05-Database/Security Model]]) |
| `ContractController` | `cosiana-rental-contracts` | Extra actions: `terminate`, `change-unit`; AJAX `cosiana_refund` |
| `InvoiceController` | `cosiana-rental-invoices` | Extra AJAX: `cosiana_quick_pay`, `cosiana_invoice_info` |
| `PaymentController` | `cosiana-rental-payments` | Extra actions: `verify`, `reject` |
| `ReservationController` | `cosiana-rental-reservations` | Extra actions: `confirm`, `cancel` |

---

## Routing Convention

WordPress registers each slug as an admin menu page. The `index()` method is the single callback for every page request:

```
GET  /wp-admin/admin.php?page=cosiana-rental-contracts           → listItems()
GET  /wp-admin/admin.php?page=cosiana-rental-contracts&action=new  → create() [form]
POST /wp-admin/admin.php?page=cosiana-rental-contracts&action=new  → store()
GET  /wp-admin/admin.php?page=cosiana-rental-contracts&action=edit&id=42 → edit() [form]
POST /wp-admin/admin.php?page=cosiana-rental-contracts&action=edit&id=42 → handleUpdate()
GET  /wp-admin/admin.php?page=cosiana-rental-contracts&action=delete&id=42&_wpnonce=... → handleDelete()
```

Delete links always embed a per-entity nonce via `wp_nonce_url('...', 'delete_contract_42')`.

---

## Template Rendering

Templates live at `templates/admin/{entity-plural}/{list|form}.php`.

```php
// AbstractController::render()
protected function render(string $template, array $data = []): void
{
    extract($data, EXTR_SKIP);
    include $this->templatePath($template);
}
```

Three shared partials are available to every template:

| Partial | Path | Purpose |
|---|---|---|
| `form-field.php` | `templates/admin/components/` | Renders a labeled `<input>` or `<select>` with inline error |
| `notices.php` | `templates/admin/components/` | Flushes transient notices set by `addNotice()` |
| `status-badge.php` | `templates/admin/components/` | Outputs a coloured `<span>` for entity status values |

---

## Nonce Strategy

| Context | Nonce | Verification |
|---|---|---|
| Create / Update forms | `wp_nonce_field(getNonceAction())` | `check_admin_referer(getNonceAction())` in `store()` / `handleUpdate()` |
| Delete links | `wp_nonce_url('...', 'delete_{entity}_{id}')` | `check_admin_referer('delete_{entity}_{id}')` in `handleDelete()` |
| AJAX endpoints | Inline JS nonce via `wp_localize_script` | `wp_verify_nonce()` in each AJAX handler |

See [[AJAX Endpoints]] for the full AJAX nonce map.
