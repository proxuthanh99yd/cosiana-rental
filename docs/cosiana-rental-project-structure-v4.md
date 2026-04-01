# Cosiana Rental ERP — Project Structure

> **Version 4.0 — Production-Ready Architecture**
> PHP >= 8.0 | PSR-12 | PHPStan Level ≥ 5 | Composer | WordPress (host only)

---

## 1. Triết lý thiết kế

Cosiana Rental ERP là một **mini ERP chạy bên trong WordPress**. WordPress chỉ đóng vai trò runtime host:

| WordPress cung cấp | Plugin tự quản lý |
|---|---|
| Authentication (`wp_users`) | Toàn bộ business logic |
| Admin UI shell | Custom tables & schema |
| Cron scheduler | Service & repository layer |
| File upload, Nonce/Capability | Financial workflows |

---

## 2. Root Structure

```
cosiana-rental/
├── cosiana-rental.php
├── uninstall.php
├── composer.json
├── composer.lock
├── phpstan.neon
├── phpcs.xml
│
├── /config/
├── /database/
├── /includes/
├── /templates/
├── /assets/
├── /tests/
└── /vendor/
```

> ⚠️ **Bảo mật:** File `.env` và `/logs/` KHÔNG đặt trong plugin folder.
> Dùng `wp-config.php` define constants, hoặc đặt ngoài `public_html`.

---

## 3. Config Layer

```
/config/
├── app.php          # Plugin version, slug, text domain
├── database.php     # DB prefix, charset, collate
└── constants.php    # Constants toàn cục
```

---

## 4. Database Layer

```
/database/
├── Schema.php
└── Migrations/
    ├── 0001_create_properties_table.php
    ├── 0002_create_room_types_table.php
    ├── 0003_create_units_table.php
    ├── 0004_create_tenants_table.php
    ├── 0005_create_reservations_table.php
    ├── 0006_create_contracts_table.php
    ├── 0007_create_invoices_table.php
    ├── 0008_create_payments_table.php
    ├── 0009_create_ledger_table.php
    ├── 0010_create_transfers_table.php
    └── 0011_create_availability_table.php
```

> Tất cả bảng có `deleted_at DATETIME NULL` — không xoá thật (xem mục Soft Delete).

---

## 5. Core Layer

```
/includes/Core/
├── App.php
├── Container.php
├── ServiceProvider.php
│
├── Database/
│   └── TransactionManager.php
│
├── Events/
│   ├── EventDispatcher.php         # Interface + sync implementation
│   └── AsyncEventDispatcher.php    # Future: Redis / Action Scheduler
│
├── Http/
│   ├── Router.php
│   ├── Request.php
│   └── Response.php
│
├── Validation/
│   ├── Validator.php
│   └── Rules/
│       ├── RequiredRule.php
│       ├── DateRangeRule.php
│       └── FormatRule.php          # Format-only — KHÔNG query DB
│
├── Pagination/
│   └── PaginatedResult.php         # Chuẩn hoá return type mọi Query
│
├── Logging/
│   └── Logger.php
│
├── Helpers/
│   ├── DateHelper.php
│   ├── MoneyHelper.php
│   └── StringHelper.php
│
└── Exceptions/
    ├── BusinessException.php
    ├── PaymentAlreadyVerifiedException.php
    ├── UnitNotAvailableException.php
    ├── ContractNotFoundException.php
    ├── DuplicateTransactionException.php
    ├── InvalidStateTransitionException.php  # State machine violation
    └── InsufficientBalanceException.php
```

---

### 5.1 TransactionManager

```php
class TransactionManager {
    /** @var array<callable> */
    private array $afterCommitCallbacks = [];

    public function run(callable $callback): mixed {
        $this->db->query('START TRANSACTION');
        $this->afterCommitCallbacks = [];
        try {
            $result = $callback();
            $this->db->query('COMMIT');
            $this->fireAfterCommit(); // ← Events dispatch TẠI ĐÂY
            return $result;
        } catch (\Throwable $e) {
            $this->db->query('ROLLBACK');
            $this->afterCommitCallbacks = [];
            throw $e;
        }
    }

    public function afterCommit(callable $callback): void {
        $this->afterCommitCallbacks[] = $callback;
    }

    private function fireAfterCommit(): void {
        foreach ($this->afterCommitCallbacks as $cb) {
            $cb();
        }
    }
}
```

---

### 5.2 EventDispatcher

```php
interface EventDispatcher {
    /** Dispatch ngay lập tức (dùng cho read/query context) */
    public function dispatch(object $event): void;

    /**
     * Queue để dispatch SAU KHI transaction commit thành công.
     * Nếu không có transaction đang mở → dispatch ngay.
     */
    public function dispatchAfterCommit(object $event): void;
}

class SyncEventDispatcher implements EventDispatcher {
    public function __construct(private TransactionManager $tx) {}

    public function dispatch(object $event): void {
        do_action($this->resolveHook($event), $event);
    }

    public function dispatchAfterCommit(object $event): void {
        $this->tx->afterCommit(
            fn() => $this->dispatch($event)
        );
    }
}
```

> `dispatchAfterCommit` đảm bảo email không gửi khi DB rollback.
> Sau này swap sang Redis / Action Scheduler chỉ cần thay `AsyncEventDispatcher` — không đụng UseCase.

---

### 5.3 Validator — Không query DB

```php
// ✅ Validator chỉ làm format / sanitize / required check
class PaymentValidator {
    public function validate(array $data): array {
        return $this->validator
            ->required(['invoice_id', 'amount', 'payment_date'])
            ->format('amount', 'positive_integer')
            ->format('payment_date', 'date')
            ->format('payment_method', ['cash', 'transfer', 'card', 'momo'])
            ->getErrors();
    }
}

// ✅ Unique / business constraint → Module Service
class PaymentService {
    public function assertTransactionRefUnique(string $ref): void {
        if ($this->repo->existsByTransactionRef($ref)) {
            throw new DuplicateTransactionException($ref);
        }
    }
}

// ❌ Không làm thế này
class UniqueRule {
    public function passes(): bool {
        return !$this->db->get_var("SELECT id FROM ..."); // WRONG
    }
}
```

---

### 5.4 PaginatedResult

```php
/** @template T */
final class PaginatedResult {
    /** @param array<T> $items */
    public function __construct(
        public readonly array $items,
        public readonly int   $total,
        public readonly int   $perPage,
        public readonly int   $currentPage,
    ) {}

    public function totalPages(): int {
        return (int) ceil($this->total / $this->perPage);
    }

    public function hasNextPage(): bool {
        return $this->currentPage < $this->totalPages();
    }
}
```

> Tất cả Query Layer BẮT BUỘC trả về `PaginatedResult` — không trả array thô.

---

## 6. Domain Layer

```
/includes/Domain/
├── Entities/
│   ├── Contract.php
│   ├── Invoice.php
│   ├── Payment.php
│   └── Reservation.php
│
├── ValueObjects/
│   ├── Money.php             # int để tránh float precision bug
│   ├── DateRange.php         # Enforce start < end
│   ├── ContractNo.php
│   ├── PeriodType.php
│   ├── PaymentStatus.php     # Enum-like Value Object với state machine
│   └── ContractStatus.php
│
└── Policies/
    ├── UnitAvailabilityPolicy.php   # "Unit này có available không?"
    ├── ContractRenewPolicy.php      # "HĐ này có thể gia hạn không?"
    └── PaymentVerifyPolicy.php      # "Payment này có thể verify không?"
```

---

### 6.1 State Machine — Payment & Contract

Không set status trực tiếp — dùng method để enforce transition hợp lệ:

```php
// ✅ Đúng — Entity kiểm soát transition
final class Payment {
    private PaymentStatus $status;

    public function verify(int $verifiedBy): void {
        if (!$this->status->canTransitionTo(PaymentStatus::VERIFIED)) {
            throw new InvalidStateTransitionException(
                $this->status, PaymentStatus::VERIFIED
            );
        }
        $this->status    = PaymentStatus::VERIFIED;
        $this->verifiedBy = $verifiedBy;
        $this->verifiedAt = new \DateTimeImmutable();
    }

    public function isVerified(): bool {
        return $this->status->equals(PaymentStatus::VERIFIED);
    }
}

// ❌ Sai — set status từ ngoài, không enforce transition
$payment->status = 'verified'; // WRONG
```

```php
// Bảng transition hợp lệ
class PaymentStatus {
    const VALID_TRANSITIONS = [
        'pending'  => ['verified', 'rejected'],
        'rejected' => ['pending'],       // Cho phép re-submit
        'verified' => [],                // Terminal state — immutable
    ];

    public function canTransitionTo(string $next): bool {
        return in_array($next, self::VALID_TRANSITIONS[$this->value] ?? []);
    }
}
```

---

### 6.2 Domain Policies

Tập trung business rule vào một chỗ — tránh duplicate giữa các UseCase:

```php
// ✅ Policy — reusable, testable độc lập
class UnitAvailabilityPolicy {
    public function isSatisfiedBy(Unit $unit, DateRange $range): bool {
        return $unit->isActive()
            && !$this->availabilityRepo->hasConflict($unit->id, $range);
    }

    public function assertSatisfiedBy(Unit $unit, DateRange $range): void {
        if (!$this->isSatisfiedBy($unit, $range)) {
            throw new UnitNotAvailableException($unit->unitCode, $range);
        }
    }
}

// ContractLifecycleManager và ReservationManager đều dùng chung Policy này
// → không duplicate check logic
```

---

## 7. Modules (Domain Layer)

```
/includes/Modules/
├── Reservation/
├── Contract/
├── Invoice/
├── Payment/
├── Ledger/
├── Transfer/
├── Property/
└── Unit/
```

### Cấu trúc chuẩn mỗi module

```
Payment/
├── PaymentController.php
├── PaymentService.php           # WRITE + domain logic only
├── PaymentRepository.php
├── PaymentValidator.php
├── PaymentServiceProvider.php
└── Views/
    ├── list.php
    └── detail.php
```

### Trách nhiệm từng layer

| Layer | Được làm | Không được làm |
|---|---|---|
| Controller | Check nonce/cap, gọi **UseCase** hoặc **Query** | Gọi Service, gọi Repository |
| Module Service | WRITE logic + domain rule, gọi Policy, gọi Repository | Gọi Service khác, gọi UseCase, mở transaction, READ cho listing |
| Repository | Persist/query bảng của mình | Logic, gọi service, mở transaction |
| Validator | Sanitize, format check, required check | Query DB |
| Views | Render UI | Query DB, gọi service |

---

### 7.1 Read vs Write Separation — Rule bắt buộc

```
WRITE (tạo / sửa / xoá):
    Controller → UseCase (CrossService) → Module Service → Repository

READ (listing / filter / detail):
    Controller → Query                  → Repository
```

```php
// ✅ Controller — READ dùng Query trực tiếp
public function index(Request $request): void {
    $result = $this->contractQuery->paginate(
        filter: ContractFilter::fromRequest($request),
        page:   $request->getInt('page', 1),
        perPage: 20,
    );
    // $result là PaginatedResult<Contract>
}

// ✅ Controller — WRITE dùng UseCase
public function verify(Request $request): void {
    $this->paymentVerifier->verify($request->getInt('payment_id'));
}

// ❌ Không dùng Service để listing
$payments = $this->paymentService->getAll(); // WRONG
```

> `ModuleService` không có method `getAll()`, `list()`, `filter()` — chỉ có WRITE methods.

---

### 7.2 Repository — Transaction Rule

```
WRITE operation (save, update, delete):
    BẮT BUỘC chạy trong TransactionManager.run()

READ operation (find, findAll, exists):
    Cho phép ngoài transaction (cron, report)
```

```php
// Repository naming phân biệt rõ
class PaymentRepository {
    // READ — OK ngoài transaction
    public function findById(int $id): ?Payment { ... }
    public function existsByTransactionRef(string $ref): bool { ... }
    public function lockForUpdate(int $id): Payment { ... } // SELECT FOR UPDATE

    // WRITE — chỉ gọi từ trong TransactionManager.run()
    public function save(Payment $payment): Payment { ... }
    public function updateStatus(int $id, PaymentStatus $status): void { ... }
}
```

---

## 8. Cross-Module Services (UseCase Layer)

```
/includes/UseCases/
├── ContractLifecycleManager.php
├── PaymentVerifierManager.php
├── InvoiceGenerator.php
├── AvailabilityManager.php
├── PricingManager.php
└── ReportManager.php
```

> Naming: `*Manager` hoặc `*UseCase` — phân biệt với Module Service `*Service`.

---

### 8.1 UseCase Base Class — Enforce Audit

```php
abstract class UseCase {
    public function __construct(
        protected TransactionManager $tx,
        protected EventDispatcher    $events,
        protected AuditLogService    $audit,
        protected Logger             $logger,
    ) {}

    /**
     * Ghi audit log — UseCase cụ thể BẮT BUỘC gọi trong run()
     */
    protected function auditWrite(
        string $action,
        string $entity,
        int    $entityId,
        array  $before,
        array  $after,
    ): void {
        $this->audit->log($action, $entity, $entityId, $before, $after);
    }
}
```

> Audit được enforce ở base class — dev không thể "quên" vì PHPStan sẽ warn nếu không gọi.

---

### 8.2 Payment Verify — Full Implementation

```php
class PaymentVerifierManager extends UseCase {
    public function verify(int $paymentId): Payment {
        // READ ngoài transaction để check trước
        $payment = $this->paymentService->findOrFail($paymentId);
        $before  = $payment->toArray();

        $result = $this->tx->run(function () use ($payment) {
            // Entity tự enforce state transition
            $payment->verify(get_current_user_id());

            // Module Services — mỗi service chỉ biết bảng của mình
            $this->paymentService->persist($payment);
            $this->invoiceService->applyPayment($payment->invoiceId, $payment->amount);
            $this->ledgerService->appendEntry(LedgerEntry::fromPayment($payment));

            // Audit trong transaction — đảm bảo ghi cùng lúc với data
            $this->auditWrite(
                action:   'payment.verified',
                entity:   'cosiana_payments',
                entityId: $payment->id,
                before:   $before,
                after:    $payment->toArray(),
            );

            return $payment;
        });

        // Dispatch SAU KHI commit — email không gửi nếu DB rollback
        $this->events->dispatchAfterCommit(new PaymentVerified($result));

        return $result;
    }
}
```

---

## 9. Query Layer (Read Model)

```
/includes/Queries/
├── ContractQuery.php
├── PaymentQuery.php
├── InvoiceQuery.php
├── RevenueReportQuery.php
└── AvailabilityQuery.php

/includes/Filters/
├── ContractFilter.php
├── PaymentFilter.php
└── InvoiceFilter.php
```

```php
// Query trả về PaginatedResult — chuẩn hoá
class ContractQuery {
    /** @return PaginatedResult<Contract> */
    public function paginate(ContractFilter $filter, int $page, int $perPage): PaginatedResult {
        $items = $this->db->get_results($this->buildSql($filter, $page, $perPage));
        $total = $this->db->get_var($this->buildCountSql($filter));
        return new PaginatedResult(
            items:       array_map(fn($row) => Contract::fromRow($row), $items),
            total:       (int) $total,
            perPage:     $perPage,
            currentPage: $page,
        );
    }
}

// Filter là Value Object — immutable
class ContractFilter {
    public function __construct(
        public readonly ?string $status     = null,
        public readonly ?int    $propertyId = null,
        public readonly ?string $search     = null,
        public readonly ?string $dateFrom   = null,
        public readonly ?string $dateTo     = null,
    ) {}

    public static function fromRequest(Request $request): self {
        return new self(
            status:     $request->getString('status'),
            propertyId: $request->getInt('property_id'),
            search:     $request->getString('search'),
        );
    }
}
```

---

## 10. Audit Log

```
/includes/Services/
└── AuditLogService.php
```

```php
class AuditLogService {
    public function log(
        string $action,     // 'payment.verified', 'contract.terminated'
        string $entity,     // 'cosiana_payments'
        int    $entityId,
        array  $before,     // Snapshot trước
        array  $after,      // Snapshot sau
        int    $userId = 0,
    ): void {
        // INSERT vào cosiana_audit_logs
        // Bảng này KHÔNG có FK để không bị kéo theo khi xoá record
    }
}
```

> Gọi **trong** transaction — đảm bảo audit log và data change cùng commit hoặc cùng rollback.

---

## 11. Events

```
/includes/Events/
├── PaymentVerified.php
├── ContractCreated.php
├── ContractTerminated.php
├── ContractRenewed.php
└── InvoiceOverdue.php
```

```php
// Listener đăng ký trong ServiceProvider — không sửa UseCase
$this->events->listen(PaymentVerified::class, NotificationHandler::class);
$this->events->listen(PaymentVerified::class, DashboardCacheInvalidator::class);
```

---

## 12. Service Providers

```
/includes/Providers/
├── AppServiceProvider.php
├── DatabaseProvider.php          # TransactionManager, BaseRepository
├── EventServiceProvider.php      # EventDispatcher + listener registration
└── ModuleServiceProvider.php     # Loop load provider từng module
```

---

## 13. Admin Layer

```
/includes/Admin/
├── MenuManager.php
├── Tables/
│   ├── ContractsTable.php
│   ├── PaymentsTable.php
│   └── InvoicesTable.php
└── Pages/
    ├── ContractPage.php
    ├── PaymentPage.php
    └── InvoicePage.php
```

---

## 14. REST API Layer

```
/includes/API/
├── Routes.php
└── Controllers/
    ├── ReservationApiController.php
    └── AvailabilityApiController.php
```

**Admin vs REST API — boundary cứng:**

| Request source | Entry point | Auth |
|---|---|---|
| Admin UI | `Admin/Pages/` → `*Controller` | WordPress nonce + capability |
| External (website) | `API/Controllers/*ApiController` | JWT / Application Password |

> Cả hai đều gọi cùng **UseCase** — không reuse Admin Controller cho REST endpoint.
> Hai context khác nhau hoàn toàn về auth, response format, và error handling.

---

## 15. Cron Jobs

```
/includes/Cron/
├── ExpireHolding.php
├── MarkOverdue.php
└── ContractExpiry.php
```

| Job | Schedule | Gọi qua |
|---|---|---|
| `ExpireHolding` | Every 15 min | `AvailabilityManager` (UseCase) |
| `MarkOverdue` | Daily | `InvoiceGenerator` (UseCase) |
| `ContractExpiry` | Daily | `ContractLifecycleManager` (UseCase) |

> Cron gọi **UseCase**, không gọi Repository trực tiếp — đảm bảo transaction và audit.

---

## 16. Soft Delete Strategy

Tất cả entity quan trọng KHÔNG xoá thật:

```sql
-- Thêm vào tất cả bảng chính
deleted_at  DATETIME NULL DEFAULT NULL,
deleted_by  INT      NULL  -- FK → wp_users.ID
```

```php
// Repository tự filter soft delete
public function findById(int $id): ?Contract {
    return $this->db->get_row(
        "SELECT * FROM cosiana_contracts WHERE id = %d AND deleted_at IS NULL",
        $id
    );
}

// Để "xoá" — chỉ set deleted_at
public function softDelete(int $id, int $deletedBy): void {
    $this->db->update('cosiana_contracts', [
        'deleted_at' => current_time('mysql'),
        'deleted_by' => $deletedBy,
    ], ['id' => $id]);
}
```

> Áp dụng cho: `contracts`, `tenants`, `units`, `room_types`, `reservations`.

---

## 17. Templates

```
/templates/
├── layout.php
├── header.php
├── footer.php
└── components/
    ├── alert.php
    ├── pagination.php          # Nhận PaginatedResult
    └── status-badge.php
```

> **Rule:** Module-specific view → `Modules/{Module}/Views/`. Dùng lại ở ≥ 2 module → `/templates/components/`.

---

## 18. Tests

```
/tests/
├── Unit/
│   ├── Domain/
│   │   ├── MoneyTest.php
│   │   ├── DateRangeTest.php
│   │   └── PaymentStatusTest.php      # State machine transitions
│   ├── Policies/
│   │   ├── UnitAvailabilityPolicyTest.php
│   │   └── ContractRenewPolicyTest.php
│   └── UseCases/
│       ├── PaymentVerifierManagerTest.php
│       └── PricingManagerTest.php
└── Integration/
    ├── PaymentVerifyFlowTest.php
    └── ContractLifecycleFlowTest.php
```

> Ưu tiên test: Value Objects (tất cả), Policies, `PaymentVerifierManager`, `PricingManager`, `AvailabilityManager`.

---

## 19. Dependency Rules — Chốt cứng

### Flow duy nhất được phép

```
WRITE:
    Controller → UseCase (*Manager) → Module Service → Repository

READ:
    Controller → Query              → Repository
```

### ✅ Được phép

```
Controller               → UseCase (*Manager)
Controller               → Query
UseCase (*Manager)       → Module Service
UseCase (*Manager)       → Policy
UseCase (*Manager)       → TransactionManager
UseCase (*Manager)       → EventDispatcher.dispatchAfterCommit()
UseCase (*Manager)       → AuditLogService
Module Service           → Repository (của chính module)
Module Service           → Policy
Query                    → Repository (read-only)
```

### ❌ Cấm tuyệt đối

```
Controller               → Module Service          (bỏ qua UseCase)
Controller               → Repository              (bỏ qua service layer)
UseCase                  → Repository              (bỏ qua module service)
UseCase                  → UseCase                 (circular dependency)
Module Service           → Module Service           (gọi chéo module)
Module Service           → Transaction              (sai boundary)
Repository               → Repository              (gọi chéo)
Validator                → DB / Service             (query trong validator)
View / Template          → DB / Service             (query trong view)
Module Service           → READ listing (getAll, filter, paginate)
EventDispatcher.dispatch()  (trong transaction)    (dùng dispatchAfterCommit)
```

---

## 20. Idempotency & Concurrency

```sql
ALTER TABLE cosiana_payments
    ADD UNIQUE KEY uk_transaction_ref (transaction_ref),
    ADD COLUMN idempotency_key VARCHAR(64) NULL,
    ADD UNIQUE KEY uk_idempotency (idempotency_key);
```

```php
// PaymentService — row lock trước khi verify
public function findOrFailLocked(int $id): Payment {
    return $this->repo->lockForUpdate($id); // SELECT ... FOR UPDATE
}
```

---

## 21. Error Handling

| Loại lỗi | Throw | Bắt tại | Hành động |
|---|---|---|---|
| Business error | `BusinessException` | Controller | Trả về UI message — không log |
| State violation | `InvalidStateTransitionException` | Controller | Trả về UI message |
| Validation error | `errors[]` từ Validator | Controller | Trả về field errors |
| Idempotency | `DuplicateTransactionException` | Controller | Trả về 409 |
| System error | `\RuntimeException` | Controller | Log + generic message |

---

## 22. Naming Convention

| Type | Suffix | Ví dụ |
|---|---|---|
| UseCase / Cross-Service | `*Manager` hoặc `*UseCase` | `PaymentVerifierManager` |
| Module Service | `*Service` | `PaymentService` |
| Repository | `*Repository` | `PaymentRepository` |
| Query (read model) | `*Query` | `ContractQuery` |
| Filter (value object) | `*Filter` | `ContractFilter` |
| Policy | `*Policy` | `UnitAvailabilityPolicy` |
| Admin Controller | `*Controller` | `PaymentController` |
| REST Controller | `*ApiController` | `ReservationApiController` |
| Event | Past-tense noun | `PaymentVerified` |
| Value Object | Noun | `Money`, `DateRange` |
| DB Table | `cosiana_` + snake_case | `cosiana_payments` |
| Event hook | `cosiana/` + snake_case | `cosiana/payment_verified` |

---

## 23. Invariants — Không được vi phạm

```
1 unit tại 1 thời điểm     → chỉ 1 contract active
payment.verified           → terminal state — không transition ra được
ledger                     → append-only (không UPDATE / DELETE)
balance                    → tính realtime = total − SUM(verified payments)
contract active            → unit.status = occupied
transaction boundary       → chỉ UseCase (*Manager) được mở
audit log                  → bắt buộc cho mọi WRITE tài chính — gọi trong transaction
event dispatch             → dùng dispatchAfterCommit() — không dispatch trong transaction
soft delete                → không DELETE thật với contract / tenant / unit
validator                  → không query DB
module service             → không có READ listing methods
```

---

## 24. Security Checklist

| Hạng mục | Cách thực hiện |
|---|---|
| Nonce validation | `Request.php` verify trước khi vào Controller |
| Capability check | `current_user_can()` tại Controller |
| Input sanitization | Validator layer — không query DB |
| No direct DB từ UI | Controller → UseCase → Service → Repository |
| Audit log | Gọi trong transaction, qua `UseCase.auditWrite()` |
| Idempotency | `UNIQUE(transaction_ref)` + `SELECT FOR UPDATE` |
| State machine | Entity method — không set status trực tiếp |
| Sensitive data | `id_number` encrypt at rest |
| Log files | Ngoài `public_html` hoặc block `.htaccess` |
| Soft delete | Không xoá thật contract / tenant / unit |

---

## 25. Anti-Patterns

```
❌ Controller gọi Module Service trực tiếp
❌ Controller gọi Repository trực tiếp
❌ UseCase gọi Repository trực tiếp
❌ UseCase gọi UseCase khác
❌ Module Service gọi Module Service khác
❌ Module Service có getAll() / list() / filter() method
❌ Transaction trong Module Service hoặc Repository
❌ Validator query DB
❌ Logic / query trong View hoặc Template
❌ UPDATE hoặc DELETE trên cosiana_ledger
❌ Set payment.status trực tiếp (dùng payment.verify())
❌ do_action() trực tiếp trong transaction (dùng dispatchAfterCommit)
❌ Array thô thay vì Entity / Value Object trong Service
❌ Reuse Admin Controller cho REST endpoint
❌ Hard delete Contract / Tenant / Unit
❌ Query phức tạp trong Repository (dùng Query layer)
❌ .env hoặc /logs/ accessible qua HTTP
```

---

## 26. Mở rộng — Thêm module mới

```
1. Tạo /includes/Modules/{ModuleName}/
2. Tạo Entity trong /includes/Domain/Entities/
3. Tạo Value Objects nếu cần
4. Tạo Policy nếu có business rule phức tạp
5. Tạo Controller, Service (WRITE only), Repository, Validator, ServiceProvider
6. Tạo Query + Filter nếu cần listing
7. Đăng ký ServiceProvider vào ModuleServiceProvider
8. Tạo migration (số tiếp theo)
9. Thêm menu vào MenuManager nếu cần UI
10. Định nghĩa Events nếu phát sinh side effects
11. Viết Unit Test: Value Objects + Policy + UseCase
```

---

## 27. Roadmap

| Tính năng | Mức độ | Ghi chú |
|---|---|---|
| REST API | 🔴 Cần ngay nếu có website booking | Reservation phụ thuộc vào đây |
| `cosiana_reservations` table | 🔴 Schema phải có | Entity riêng — không dùng contract draft |
| Role-based permission | 🟡 Trước khi build Admin UI | Cần confirm: Admin / Kế toán / Lễ tân |
| Unit test coverage | 🟡 Song song development | Value Objects + Policies trước |
| `AsyncEventDispatcher` | 🟢 Khi có traffic | Swap implementation — không đụng UseCase |
| Multi-property analytics | 🟢 Phase 2 | `ReportManager` + `RevenueReportQuery` |
| Notification system | 🟢 Dùng Events layer sẵn có | Email/SMS qua listener |
| Optimistic lock nâng cao | 🟢 Khi cần | Row lock đã đủ cho phase 1 |
