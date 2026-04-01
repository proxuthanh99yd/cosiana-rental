---
tags:
  - architecture
  - overview
  - plugin
aliases:
  - Plugin Architecture
  - Cosiana Architecture
---

# Architecture Overview

> **Plugin slug:** `cosiana-rental` | **Table prefix:** `{wp_prefix}cosiana_`
> Senior reference for the full structural picture of the Cosiana Rental ERP WordPress plugin.

---

## Tech Stack

| Layer | Technology | Notes |
|---|---|---|
| Language | PHP 8.1+ | `declare(strict_types=1)` everywhere |
| Platform | WordPress 6.0+ | Hooks, `$wpdb`, `WP_List_Table`, `WP_Cron` |
| Database | MySQL 5.7+ / MariaDB 10.3+ (InnoDB) | All tables InnoDB for transaction support |
| Autoloader | PSR-4 via Composer | `Cosiana\` → `includes/`, `Cosiana\Database\` → `database/` |
| Coding Standard | PSR-12 | Enforced via `composer phpcs` |
| Static Analysis | PHPStan level 6 | `composer phpstan` |
| Frontend | Vanilla CSS + JS | No build step, no npm |
| i18n | `.po` / `.mo` | `languages/` directory, text domain `cosiana-rental` |
| Plugin slug | `cosiana-rental` | |
| Table prefix | `{wp_prefix}cosiana_` | e.g. `wp_cosiana_contracts` |
| Money | Integer VND | Via `Money` value object — no decimals, no floats |

---

## 5-Layer Architecture

Strict dependency direction: **top layers depend on lower layers only**. No upward references.

```mermaid
graph TD
    P["<b>Presentation Layer</b><br/>Controllers · ListTables · Templates<br/><i>includes/Admin/</i>"]
    U["<b>Use Case Layer</b><br/>Orchestration · Transactions · Events<br/><i>includes/UseCases/</i>"]
    S["<b>Service Layer</b><br/>Validation · CRUD · Audit<br/><i>includes/Services/</i>"]
    D["<b>Domain Layer</b><br/>Entities · ValueObjects · Policies<br/><i>includes/Domain/</i>"]
    I["<b>Infrastructure Layer</b><br/>Repositories · Database · Events · Cron<br/><i>includes/Repositories/ · includes/Core/</i>"]

    P --> U
    P --> S
    U --> S
    U --> D
    U --> I
    S --> D
    S --> I
    D --> D
    I --> D

    style P fill:#4a6fa5,color:#fff,stroke:#2e4a7a
    style U fill:#5a8a6a,color:#fff,stroke:#3a6a4a
    style S fill:#8a6a4a,color:#fff,stroke:#6a4a2a
    style D fill:#7a4a8a,color:#fff,stroke:#5a2a6a
    style I fill:#5a5a5a,color:#fff,stroke:#3a3a3a
```

### Layer Responsibilities

| Layer | Responsibility | Key Rule |
|---|---|---|
| **Presentation** | Render UI, handle HTTP (WP admin), AJAX dispatch | No business logic; delegates everything |
| **Use Case** | Orchestrate multi-service operations, wrap in DB transaction, dispatch events | One use case = one business action |
| **Service** | Validate input, CRUD via repositories, write audit logs | One service per aggregate root |
| **Domain** | Entities, Value Objects, Policies, invariants | Pure PHP — zero WP/DB dependencies |
| **Infrastructure** | Data access (repositories), DB transactions, event bus, cron | Implements interfaces defined by upper layers |

---

## Directory Tree

```
cosiana-rental/
├── cosiana-rental.php              # Entry point — constants, bootstrap
├── composer.json
├── config/
│   ├── app.php                     # App-level config (version, slug)
│   ├── constants.php               # Defined constants
│   └── database.php                # DB config / table name helpers
├── database/
│   ├── Migration.php               # Abstract base class for migrations
│   ├── Schema.php                  # Migration runner + tracking
│   └── Migrations/                 # 22 migration files (Migration_NNN_*)
├── includes/
│   ├── Core/
│   │   ├── App.php                 # Application bootstrap
│   │   ├── Container.php           # IoC / DI container
│   │   ├── ServiceProvider.php     # Abstract provider base
│   │   ├── Database/
│   │   │   └── TransactionManager.php
│   │   ├── Http/
│   │   │   └── Router.php          # WP admin menu manager
│   │   ├── Validation/
│   │   │   ├── Validator.php
│   │   │   └── Rules/              # Required, Numeric, Email, …
│   │   ├── Events/
│   │   │   ├── EventDispatcherInterface.php
│   │   │   └── SyncEventDispatcher.php
│   │   └── Helpers/                # Global utility functions
│   ├── Domain/
│   │   ├── Entities/               # 10 entities (Contract, Invoice, …)
│   │   ├── ValueObjects/           # Money, DateRange, ContractNo, PeriodType, PaymentStatus
│   │   └── Policies/               # ContractPolicy, PaymentPolicy, UnitAvailabilityPolicy
│   ├── Events/                     # 7 event DTOs (plain readonly classes)
│   ├── Filters/                    # Per-entity query filter classes
│   ├── Queries/                    # Read-only query wrappers
│   ├── Repositories/               # 11 repositories (extend AbstractRepository)
│   ├── Services/                   # 12 services (one per aggregate)
│   ├── UseCases/                   # 12 use cases (extend UseCase base)
│   ├── Admin/
│   │   ├── Controllers/            # 14 controllers (extend AbstractController)
│   │   └── ListTables/             # 11 WP_List_Table subclasses
│   ├── Cron/
│   │   ├── CronScheduler.php
│   │   └── Jobs/                   # 3 cron job classes
│   └── Providers/
│       ├── DatabaseServiceProvider.php
│       ├── AppServiceProvider.php
│       ├── ModuleServiceProvider.php
│       └── EventServiceProvider.php
├── templates/
│   └── admin/
│       ├── {entity-plural}/
│       │   ├── list.php
│       │   └── form.php
│       └── components/
│           ├── form-field.php
│           ├── notices.php
│           └── status-badge.php
├── assets/
│   ├── css/                        # Vanilla CSS (shared + per-module)
│   └── js/                         # Vanilla JS (shared + per-module)
└── languages/
    └── cosiana-rental-vi.po / .mo
```

---

## Request Flow — Admin Page

```mermaid
sequenceDiagram
    participant WP as WordPress Core
    participant Menu as admin_menu hook
    participant Router as Router
    participant Cont as Container
    participant Ctrl as Controller
    participant UC as UseCase
    participant Svc as Service
    participant Repo as Repository
    participant Evt as EventDispatcher
    participant Tmpl as Template

    WP->>Menu: fires admin_menu
    Menu->>Router: Router::registerMenus()
    Note over Router: addPage() / addSubPage() registered
    WP->>Router: user navigates → page callback fires
    Router->>Cont: Container::make(ControllerClass)
    Cont-->>Ctrl: resolved + deps injected
    Ctrl->>Ctrl: index(Request): match($action)
    Ctrl->>UC: make(UseCase)->execute($data)
    UC->>UC: transactional(fn() => ...)
    UC->>Svc: service->doSomething($data)
    Svc->>Repo: repository->insert/update/find
    Repo-->>Svc: array<string,mixed>
    Svc-->>UC: result
    UC->>Evt: dispatchAfterCommit(new Event(...))
    Note over Evt: fires after outermost COMMIT
    UC-->>Ctrl: result
    Ctrl->>Tmpl: render('entity/form', $vars)
    Tmpl-->>WP: HTML output
```

---

## Request Flow — AJAX

```mermaid
sequenceDiagram
    participant JS as Browser JS
    participant WP as WordPress Core
    participant Ctrl as Controller (AJAX method)
    participant UC as UseCase / Service
    participant DB as Database

    JS->>WP: POST admin-ajax.php {action, nonce, data}
    WP->>Ctrl: wp_ajax_cosiana_{action} hook fires
    Ctrl->>Ctrl: wp_verify_nonce($nonce, $action)
    Ctrl->>Ctrl: current_user_can($capability)
    alt nonce invalid or no capability
        Ctrl-->>JS: wp_send_json_error(['message' => ...], 403)
    end
    Ctrl->>UC: execute($sanitizedData)
    UC->>DB: transactional operations
    DB-->>UC: result
    UC-->>Ctrl: result
    Ctrl-->>JS: wp_send_json_success($payload)
```

---

## Design Patterns

| Pattern | Where Used | Notes |
|---|---|---|
| **Repository** | `includes/Repositories/` | Extends `AbstractRepository`; returns `array<string,mixed>` |
| **Service Layer** | `includes/Services/` | One service per aggregate root; owns validation + audit |
| **Use Case** | `includes/UseCases/` | One class = one business operation; orchestrates services |
| **Value Object** | `includes/Domain/ValueObjects/` | `Money`, `DateRange`, `ContractNo`, `PeriodType`, `PaymentStatus` |
| **Rich Domain Model** | `includes/Domain/Entities/` | Entities carry behaviour, not just data bags |
| **Policy** | `includes/Domain/Policies/` | Encapsulates complex business rules (`ContractPolicy`, etc.) |
| **Domain Events** | `includes/Events/` | Plain readonly DTOs; fired via `SyncEventDispatcher` |
| **Unit of Work** | `TransactionManager` | Savepoint-based nesting; `afterCommit` callbacks |
| **Soft Delete** | `SoftDeletes` trait | Repositories filter `deleted_at IS NULL` by default |
| **IoC Container** | `includes/Core/Container.php` | Custom; reflection-based auto-wiring |
| **Template Method** | `AbstractController`, `AbstractRepository`, `UseCase` | Base class defines skeleton; subclass fills steps |
| **Strategy** | Validation rules | Interchangeable rule objects passed to `Validator` |
| **Idempotency** | `PaymentVerifierManager` | Guard against double-verification via status check |

---

## Cross-Reference

- [[Container]] — IoC container internals
- [[ServiceProvider]] — binding registration & boot sequence
- [[Router]] — admin menu structure
- [[TransactionManager]] — nested transactions & afterCommit
- [[Migration System]] — database schema evolution
- [[Plugin Lifecycle]] — activation, deactivation, boot sequence
