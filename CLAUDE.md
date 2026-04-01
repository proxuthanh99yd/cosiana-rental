# Cosiana Rental ERP

WordPress plugin for property rental management (contracts, invoices, payments, booking calendar). Vietnamese market, all money in VND (integer, no decimals).

## Knowledge base

Detailed architecture docs are in `docs/vault/` (Obsidian vault). Read the relevant file before making changes to unfamiliar areas:

- `docs/vault/00-Home/Home.md` — Index of all docs
- `docs/vault/01-Architecture/` — Container, ServiceProvider, Router, TransactionManager, Migrations, Lifecycle
- `docs/vault/02-Domain/` — ERD, Entities (state machines), Value Objects, Policies, Events
- `docs/vault/03-Services/` — All 11 services, 12 use cases, validation rules, AbstractRepository
- `docs/vault/04-Presentation/` — Controllers, AJAX endpoints, CSS/JS assets
- `docs/vault/05-Database/` — Full schema (12 tables), security model
- `docs/vault/06-Flows/` — Booking→Active, Quick Pay, Unit Transfer, Refund (with sequence diagrams)
- `docs/vault/07-Runbooks/` — Cron jobs, error handling patterns
- `docs/vault/08-Reference/` — Helpers, Glossary

## Quick commands

```bash
composer phpstan   # Static analysis (level 6)
composer phpcs     # Lint (PSR-12)
composer phpcbf    # Auto-fix lint
```

No build step. Plain PHP + vanilla CSS/JS.

## Architecture

5-layer DDD-lite, strict dependency direction (top depends on bottom only):

```
Controllers  (Admin UI + AJAX, extends AbstractController)
UseCases     (orchestration + DB transaction + event dispatch, extends UseCase)
Services     (validation + CRUD + audit, one per entity)
Repositories (data access, extends AbstractRepository, returns array<string,mixed>)
Domain       (Entities, ValueObjects, Policies)
```

- **DI container**: `Core\Container` — `bind()`, `singleton()`, `instance()`, `make()`
- **4 providers** registered in order: Database → App → Module → Event
- **All bindings are singletons** in `ModuleServiceProvider`

## Code conventions

- PHP 8.1+, `declare(strict_types=1)` in every file
- PSR-4: `Cosiana\` → `includes/`, `Cosiana\Database\` → `database/`
- PSR-12 coding standard
- One class per file, PascalCase classes, camelCase methods, snake_case DB columns
- Use `match` expressions, constructor promotion, readonly properties, enums
- Money as integer VND via `Money` value object
- Contract numbers: `CSN-YYYY-NNNN` via `ContractNo` value object

## Key patterns

### Controllers

- Extend `AbstractController`, implement `getSlug()`, `getNonceAction()`, `getEntityLabel()`
- Route via `?action=` param → `match` dispatches to `listItems`, `create`, `edit`, etc.
- AJAX: `wp_ajax_cosiana_*` hooks registered in `AppServiceProvider::boot()`
- Nonces: `check_admin_referer()` for forms, `wp_verify_nonce()` for AJAX

### UseCases

- Extend `UseCase` base class
- Wrap logic in `$this->transactional(fn () => ...)` for DB transaction
- Dispatch events via `$this->events->dispatchAfterCommit()` (fires only after commit)

### Services

- Validate input via `Validator` with rule classes (Required, Numeric, Email, etc.)
- Delegate persistence to repositories
- Log mutations via `AuditLogService::log(action, entity, entityId, before, after)`

### Repositories

- Extend `AbstractRepository` — provides `find`, `all`, `insert`, `update`, `delete`, `paginate`
- Use `SoftDeletes` trait for soft deletion (`deleted_at` column)
- Return `array<string, mixed>`, not entity objects

### Database

- 22 migrations in `database/Migrations/` named `Migration_NNN_Description`
- Tables prefixed `wp_cosiana_*`, tracked in `cosiana_migrations` table
- Use `dbDelta()` for CREATE, raw `$wpdb->query()` for ALTER/DROP
- Auto-runs pending migrations on plugin version change

### Events

- 7 events: ContractCreated/Activated/Terminated/Expired/UnitChanged, PaymentVerified, InvoiceOverdue
- Events are plain DTOs with readonly properties
- `SyncEventDispatcher` bridges to WP hooks: `cosiana_rental_{snake_case_event}`

### Templates

- Path: `templates/admin/{entity-plural}/{list|form}.php`
- Rendered via `extract()` + `include` in `AbstractController::render()`
- 3 shared components: `form-field.php`, `notices.php`, `status-badge.php`

## Domain entities & states

| Entity     | Statuses                              |
|------------|---------------------------------------|
| Contract   | booking → active → terminated/expired |
| Invoice    | draft → issued → paid/overdue         |
| Payment    | pending → verified/rejected           |
| Reservation| holding → confirmed/cancelled         |

## File layout

```
cosiana-rental.php           # Entry point
config/                      # constants, app config, database config
includes/
  Core/                      # Container, App, ServiceProvider, Database, Http, Validation, Events, Helpers
  Domain/Entities/           # 10 entities
  Domain/ValueObjects/       # Money, DateRange, ContractNo, PeriodType, PaymentStatus
  Domain/Policies/           # ContractPolicy, PaymentPolicy, UnitAvailabilityPolicy
  Events/                    # 7 event DTOs
  Filters/                   # Per-entity query filters
  Queries/                   # Read-only query wrappers
  Repositories/              # 11 repositories
  Services/                  # 12 services
  UseCases/                  # 12 use cases
  Admin/Controllers/         # 14 controllers
  Admin/ListTables/          # 11 WP_List_Table subclasses
  Cron/                      # CronScheduler + 3 job classes
  Providers/                 # 4 service providers
database/Migrations/         # 22 migration files
templates/admin/             # Admin page templates
assets/{css,js}/             # Vanilla CSS + JS
languages/                   # Vietnamese .po/.mo
```

## Git workflow

- Commit after each complete step
- Format: `feat: ...` / `fix: ...` / `refactor: ...`
- One logical change per commit

## Security checklist

- Sanitize all input (`sanitize_text_field`, `absint`, etc.)
- Escape all output (`esc_html`, `esc_attr`, `esc_url`)
- Verify nonces on every form/AJAX handler
- Check capabilities before mutations
- Use `$wpdb->prepare()` for all SQL with user data
- Never trust `$_GET`/`$_POST` directly
