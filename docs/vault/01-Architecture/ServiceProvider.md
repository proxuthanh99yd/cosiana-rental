---
tags:
  - architecture
  - di
  - providers
  - boot
aliases:
  - Service Provider
  - Providers
  - AppServiceProvider
  - ModuleServiceProvider
---

# ServiceProvider

**Files:**
- `includes/Core/ServiceProvider.php` — abstract base
- `includes/Providers/DatabaseServiceProvider.php`
- `includes/Providers/AppServiceProvider.php`
- `includes/Providers/ModuleServiceProvider.php`
- `includes/Providers/EventServiceProvider.php`

All four providers are registered and booted in order by `App::boot()` during the `plugins_loaded` hook. See [[Plugin Lifecycle]].

---

## Provider Base Class

`Cosiana\Core\ServiceProvider` defines two abstract methods every provider must implement:

```php
abstract class ServiceProvider
{
    public function __construct(protected Container $container) {}

    abstract public function register(): void;  // bind into container
    abstract public function boot(): void;       // register hooks, side-effects
}
```

> **Rule:** `register()` must be **pure** (only container bindings, no hooks). `boot()` is where WP hooks, menu registrations, and asset enqueuing happen — and only after all providers have been registered.

---

## Registration Order

```mermaid
flowchart LR
    DB["1. DatabaseServiceProvider\nregister()"]
    APP["2. AppServiceProvider\nregister()"]
    MOD["3. ModuleServiceProvider\nregister()"]
    EVT["4. EventServiceProvider\nregister()"]
    BOOT["boot() called on all 4\nin same order"]

    DB --> APP --> MOD --> EVT --> BOOT

    style DB fill:#5a5a5a,color:#fff
    style APP fill:#4a6fa5,color:#fff
    style MOD fill:#5a8a6a,color:#fff
    style EVT fill:#7a4a8a,color:#fff
    style BOOT fill:#8a6a4a,color:#fff
```

---

## 1. DatabaseServiceProvider

**Binds infrastructure primitives** that everything else depends on.

| Binding | Class | Notes |
|---|---|---|
| `\wpdb` | `$GLOBALS['wpdb']` | via `instance()` |
| `TransactionManager` | `TransactionManager` | singleton, receives `\wpdb` |
| Logger | WP error log wrapper | singleton |

---

## 2. AppServiceProvider

**Binds the event system** and **registers all WP hooks** in `boot()`.

### register()

| Binding | Implementation |
|---|---|
| `EventDispatcherInterface` | `SyncEventDispatcher` (singleton) |

### boot()

```mermaid
flowchart TD
    BOOT["AppServiceProvider::boot()"]
    MENU["add_action('admin_menu')\n→ Router::registerMenus()"]
    AJAX["Register wp_ajax_cosiana_*\nhooks for all AJAX actions"]
    ASSETS["add_action('admin_enqueue_scripts')\n→ enqueueAssets()"]

    BOOT --> MENU
    BOOT --> AJAX
    BOOT --> ASSETS
```

**Asset enqueue strategy:**

```php
// Shared assets — enqueued on every WP admin page
wp_enqueue_style('cosiana-shared', .../assets/css/shared.css);

// Module-specific — only when the current page slug matches
$screen = get_current_screen();
if ($screen && str_contains($screen->id, 'cosiana-contracts')) {
    wp_enqueue_style('cosiana-contracts', .../assets/css/contracts.css);
    wp_enqueue_script('cosiana-contracts', .../assets/js/contracts.js);
}
```

**AJAX hooks registered** (pattern: `wp_ajax_cosiana_{action}`):

| Action slug | Controller method |
|---|---|
| `cosiana_get_unit_price` | `UnitController::ajaxGetPrice` |
| `cosiana_check_availability` | `BookingController::ajaxCheckAvailability` |
| `cosiana_verify_payment` | `PaymentController::ajaxVerify` |
| `cosiana_quick_pay` | `PaymentController::ajaxQuickPay` |
| … | … (all AJAX endpoints) |

All AJAX handlers verify nonce + capability before delegating. See [[Architecture Overview#Request Flow — AJAX]].

---

## 3. ModuleServiceProvider

The **main binding registry** — every domain class is a singleton here.

### Repositories (11)

```php
$this->container->singleton(PropertyRepository::class,   fn($c) => new PropertyRepository($c->make(\wpdb::class)));
$this->container->singleton(RoomTypeRepository::class,   fn($c) => new RoomTypeRepository($c->make(\wpdb::class)));
$this->container->singleton(UnitRepository::class,       fn($c) => new UnitRepository($c->make(\wpdb::class)));
$this->container->singleton(TenantRepository::class,     fn($c) => new TenantRepository($c->make(\wpdb::class)));
$this->container->singleton(ReservationRepository::class,fn($c) => new ReservationRepository($c->make(\wpdb::class)));
$this->container->singleton(ContractRepository::class,   fn($c) => new ContractRepository($c->make(\wpdb::class)));
$this->container->singleton(InvoiceRepository::class,    fn($c) => new InvoiceRepository($c->make(\wpdb::class)));
$this->container->singleton(PaymentRepository::class,    fn($c) => new PaymentRepository($c->make(\wpdb::class)));
$this->container->singleton(LedgerRepository::class,     fn($c) => new LedgerRepository($c->make(\wpdb::class)));
$this->container->singleton(AuditLogRepository::class,   fn($c) => new AuditLogRepository($c->make(\wpdb::class)));
$this->container->singleton(TransferRepository::class,   fn($c) => new TransferRepository($c->make(\wpdb::class)));
```

### Services (12)

| Service | Key Dependencies |
|---|---|
| `AuditLogService` | `AuditLogRepository` |
| `PropertyService` | `PropertyRepository`, `AuditLogService` |
| `RoomTypeService` | `RoomTypeRepository`, `AuditLogService` |
| `UnitService` | `UnitRepository`, `AuditLogService` |
| `TenantService` | `TenantRepository`, `AuditLogService` |
| `ReservationService` | `ReservationRepository`, `UnitRepository`, `AuditLogService` |
| `ContractService` | `ContractRepository`, `AuditLogService` |
| `InvoiceService` | `InvoiceRepository`, `AuditLogService` |
| `PaymentService` | `PaymentRepository`, `AuditLogService` |
| `LedgerService` | `LedgerRepository`, `AuditLogService` |
| `BookingService` | `ReservationRepository`, `ContractRepository`, `UnitRepository` |
| `TransferService` | `TransferRepository`, `AuditLogService` |

### Policies (3)

| Policy | Purpose |
|---|---|
| `ContractPolicy` | Validates contract state transitions |
| `PaymentPolicy` | Guards payment verification rules |
| `UnitAvailabilityPolicy` | Checks unit availability windows |

### Use Cases (12)

| UseCase | Orchestrates |
|---|---|
| `PropertyManager` | `PropertyService` |
| `RoomTypeManager` | `RoomTypeService` |
| `UnitManager` | `UnitService` |
| `TenantManager` | `TenantService` |
| `ReservationManager` | `ReservationService`, `UnitAvailabilityPolicy` |
| `ContractLifecycleManager` | `ContractService`, `ContractPolicy`, events |
| `InvoiceGenerator` | `InvoiceService`, `ContractService` |
| `PaymentVerifierManager` | `PaymentService`, `PaymentPolicy`, `LedgerService` |
| `LedgerManager` | `LedgerService` |
| `BookingManager` | `BookingService`, `ReservationService`, `ContractService` |
| `QuickPayManager` | `PaymentService`, `LedgerService` |
| `RefundManager` | `PaymentService`, `TransferService`, `LedgerService` |

### Controllers (10)

```php
$this->container->singleton(DashboardController::class,   ...);
$this->container->singleton(PropertyController::class,    ...);
$this->container->singleton(RoomTypeController::class,    ...);
$this->container->singleton(UnitController::class,        ...);
$this->container->singleton(TenantController::class,      ...);
$this->container->singleton(ReservationController::class, ...);
$this->container->singleton(ContractController::class,    ...);
$this->container->singleton(InvoiceController::class,     ...);
$this->container->singleton(PaymentController::class,     ...);
$this->container->singleton(LedgerController::class,      ...);
```

### Cron (4)

```php
$this->container->singleton(CronScheduler::class, ...);
$this->container->singleton(ExpireContractsJob::class, ...);
$this->container->singleton(GenerateInvoicesJob::class, ...);
$this->container->singleton(MarkOverdueInvoicesJob::class, ...);
```

---

## 4. EventServiceProvider

Registers **WP hook listeners** that respond to domain events dispatched via `SyncEventDispatcher`.

```php
// Pattern: cosiana_rental_{snake_case_event}
add_action('cosiana_rental_contract_created',   [ContractCreatedListener::class, 'handle']);
add_action('cosiana_rental_payment_verified',   [PaymentVerifiedListener::class, 'handle']);
add_action('cosiana_rental_invoice_overdue',    [InvoiceOverdueListener::class,  'handle']);
// … 7 events total
```

See [[Architecture Overview#Events]] for the full event list.

---

## Cross-Reference

- [[Container]] — the container all providers bind into
- [[Router]] — menu registrations happen in `AppServiceProvider::boot()`
- [[Plugin Lifecycle]] — when providers are created and booted
- [[TransactionManager]] — bound in `DatabaseServiceProvider`
