---
tags:
  - architecture
  - routing
  - admin
  - menu
aliases:
  - Admin Router
  - Menu System
  - WP Admin Menu
---

# Router

**File:** `includes/Core/Http/Router.php`
**Class:** `Cosiana\Core\Http\Router`

The `Router` manages the entire WordPress admin menu structure for the plugin. It wraps `add_menu_page()`, `add_submenu_page()`, and direct `$GLOBALS['submenu']` injection to produce a clean, hierarchical sidebar.

---

## Overview

```mermaid
graph TD
    AP["AppServiceProvider::boot()"]
    AM["add_action('admin_menu', ...)"]
    RM["Router::registerMenus()"]
    AMP["add_menu_page() — top-level"]
    ASP["add_submenu_page() — each item"]
    SEP["$GLOBALS['submenu'] injection\n— separators"]
    CB["resolveCallback(ControllerClass)\n→ Container::make() lazy"]

    AP --> AM --> RM
    RM --> AMP
    RM --> ASP
    RM --> SEP
    ASP --> CB

    style AP fill:#4a6fa5,color:#fff
    style CB fill:#5a8a6a,color:#fff
```

---

## API

### `addPage(array $config): void`

Registers a **top-level** admin menu page via `add_menu_page()`.

```php
$router->addPage([
    'page_title'  => 'Cosiana Rental',
    'menu_title'  => 'Cosiana Rental',
    'capability'  => 'manage_options',
    'menu_slug'   => 'cosiana-rental',
    'callback'    => fn() => $this->container->make(DashboardController::class)->index(),
    'icon'        => 'dashicons-building',
    'position'    => 30,
]);
```

### `addSubPage(array $config): void`

Registers a **submenu** page under a given parent slug via `add_submenu_page()`.

```php
$router->addSubPage([
    'parent_slug' => 'cosiana-rental',
    'page_title'  => 'Contracts',
    'menu_title'  => 'Contracts',
    'capability'  => 'manage_options',
    'menu_slug'   => 'cosiana-contracts',
    'callback'    => fn() => $this->container->make(ContractController::class)->index(),
]);
```

### `addSeparator(string $parentSlug, string $label): void`

Injects a **visual separator / section label** into `$GLOBALS['submenu']` directly. WordPress has no native API for this, so the router manually appends a non-linkable item styled as a divider.

```php
$router->addSeparator('cosiana-rental', '─── CONTRACTS & BILLING ───');
```

The injected entry uses an empty capability so it's display-only and cannot be navigated to.

### `resolveCallback(string $controllerClass, string $method = 'index'): callable`

Returns a **lazy** closure that resolves the controller from the [[Container]] only when the page is actually visited. This prevents constructing all 14 controllers on every admin page load.

```php
private function resolveCallback(string $class, string $method = 'index'): callable
{
    return function () use ($class, $method) {
        $this->container->make($class)->{$method}();
    };
}
```

---

## Full Menu Structure

```
Cosiana Rental                          dashicons-building, position 30
│  (top-level page → DashboardController)
│
├── Dashboard
│
├── ─── MASTER DATA ───                 [separator label]
│
├── Properties                          → PropertyController::index()
├── Room Types                          → RoomTypeController::index()
├── Units                               → UnitController::index()
├── Tenants                             → TenantController::index()
│
├── ─── BOOKING ───                     [separator label]
│
├── Booking Calendar                    → BookingController::index()
├── Reservations                        → ReservationController::index()
│
├── ─── CONTRACTS & BILLING ───         [separator label]
│
├── Contracts                           → ContractController::index()
├── Invoices                            → InvoiceController::index()
├── Payments                            → PaymentController::index()
│
├── ─── SYSTEM ───                      [separator label]
│
├── Ledger                              → LedgerController::index()
├── Audit Logs                          → AuditLogController::index()
│
└── Seed Data                           → SeedController::index()
    (only registered when WP_DEBUG === true)
```

---

## Action Dispatching within Controllers

The `Router` only resolves **which controller** handles a page. Inside each controller, the `?action=` query parameter dispatches to the correct method via a `match` expression:

```php
// AbstractController::index()
public function index(): void
{
    $action = sanitize_key($_GET['action'] ?? 'list');

    match ($action) {
        'list'   => $this->listItems(),
        'create' => $this->create(),
        'edit'   => $this->edit(),
        'delete' => $this->delete(),
        default  => $this->listItems(),
    };
}
```

URL pattern examples:

| URL | Resolved to |
|---|---|
| `?page=cosiana-contracts` | `ContractController::listItems()` |
| `?page=cosiana-contracts&action=create` | `ContractController::create()` |
| `?page=cosiana-contracts&action=edit&id=42` | `ContractController::edit()` |

---

## Capability Map

All pages require `manage_options` by default. Fine-grained capability checks happen inside controller methods via `current_user_can()` before any mutation. See [[Architecture Overview#Security]].

---

## Separator Implementation Detail

```php
// Simplified internal implementation
private function addSeparator(string $parentSlug, string $label): void
{
    global $submenu;

    $submenu[$parentSlug][] = [
        $label,         // menu title (displayed)
        'manage_options',
        '#',            // href — non-navigable
        $label,         // page title
    ];
}
```

The separator entries are styled via shared admin CSS to appear as section headers rather than clickable links.

---

## Cross-Reference

- [[Architecture Overview]] — where routing fits in the full request flow
- [[Container]] — lazy controller resolution uses `Container::make()`
- [[ServiceProvider]] — `AppServiceProvider::boot()` registers the `admin_menu` hook
- [[Plugin Lifecycle]] — timing of menu registration
