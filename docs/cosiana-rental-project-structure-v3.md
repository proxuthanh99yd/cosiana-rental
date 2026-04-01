# Cosiana Rental ERP — Project Structure (Lưu ý UI bằng tiếng việt)

> **Version 3.0 — Chuẩn hoá**
> PHP >= 8.0 | PSR-12 | PHPStan Level ≥ 5 | Composer | WordPress (host only)

---

## 1. Triết lý thiết kế

Cosiana Rental ERP là một **mini ERP chạy bên trong WordPress**. WordPress chỉ đóng vai trò runtime host:

| WordPress cung cấp            | Plugin tự quản lý          |
| ----------------------------- | -------------------------- |
| Authentication (`wp_users`)   | Toàn bộ business logic     |
| Admin UI shell                | Custom tables & schema     |
| Cron scheduler                | Service & repository layer |
| File upload, Nonce/Capability | Financial workflows        |

---

## 2. Root Structure

```
cosiana-rental/
├── cosiana-rental.php          # Entry point — load autoload, khởi tạo App
├── uninstall.php               # Cleanup khi uninstall plugin
├── composer.json
├── composer.lock
├── phpstan.neon
├── phpcs.xml
│
├── /config/                    # Config hệ thống
├── /database/                  # Schema & migrations
├── /includes/                  # Toàn bộ application code
├── /templates/                 # Global layout & shared components
├── /assets/                    # CSS / JS
├── /tests/                     # Unit & integration tests
└── /vendor/                    # Composer packages
```

> ⚠️ **Bảo mật:** File `.env` và thư mục `/logs/` KHÔNG được đặt trong plugin folder.
> Dùng `wp-config.php` define constants, hoặc đặt ngoài `public_html`.
> Nếu bắt buộc giữ trong plugin, thêm `.htaccess` với `Deny from all`.

---

## 3. Bootstrap

### `cosiana-rental.php`

```php
require_once __DIR__ . '/vendor/autoload.php';

add_action('plugins_loaded', function () {
    (new Cosiana\Core\App())->init();
});
```

### `uninstall.php`

```php
if (!defined('WP_UNINSTALL_PLUGIN')) exit;
// Drop tables, xoá options, huỷ cron jobs
```

---

## 4. Config Layer

```
/config/
├── app.php          # Plugin version, slug, text domain
├── database.php     # DB prefix, charset, collate
└── constants.php    # Constants toàn cục
```

---

## 5. Database Layer

```
/database/
├── Schema.php                              # Chạy khi activate plugin
└── Migrations/
    ├── 0001_create_properties_table.php
    ├── 0002_create_room_types_table.php
    ├── 0003_create_units_table.php
    ├── 0004_create_tenants_table.php
    ├── 0005_create_reservations_table.php  # Entity riêng — không phải contract draft
    ├── 0006_create_contracts_table.php
    ├── 0007_create_invoices_table.php
    ├── 0008_create_payments_table.php
    ├── 0009_create_ledger_table.php
    ├── 0010_create_transfers_table.php
    └── 0011_create_availability_table.php
```

> Migration dùng sequential number (không dùng date) để tránh conflict.
> Mỗi migration chỉ quản lý một bảng duy nhất.

---

## 6. Core Layer

```
/includes/Core/
├── App.php
├── Container.php
├── ServiceProvider.php
│
├── Database/
│   └── TransactionManager.php     # Wrapper $wpdb transaction — tránh quên rollback
│
├── Events/
│   └── EventDispatcher.php        # Wrap do_action — decoupled, testable
│
├── Http/
│   ├── Router.php                  # Admin page routing
│   ├── Request.php                 # Wrapper $_POST/$GET + nonce verify
│   └── Response.php                # JSON response helper
│
├── Validation/
│   ├── Validator.php               # Rule-based validator
│   └── Rules/                      # Reusable rule classes
│       ├── RequiredRule.php
│       ├── DateRangeRule.php
│       └── UniqueRule.php
│
├── Logging/
│   └── Logger.php                  # Abstraction trên WC_Logger / error_log
│
├── Helpers/
│   ├── DateHelper.php
│   ├── MoneyHelper.php
│   └── StringHelper.php            # Sinh contract_no, invoice_no
│
└── Exceptions/
    ├── BusinessException.php               # Base — lỗi nghiệp vụ dự đoán được
    ├── PaymentAlreadyVerifiedException.php
    ├── UnitNotAvailableException.php
    ├── ContractNotFoundException.php
    ├── DuplicateTransactionException.php   # Idempotency violation
    └── InsufficientBalanceException.php
```

### `TransactionManager.php`

```php
class TransactionManager {
    public function run(callable $callback): mixed {
        $this->db->query('START TRANSACTION');
        try {
            $result = $callback();
            $this->db->query('COMMIT');
            return $result;
        } catch (\Throwable $e) {
            $this->db->query('ROLLBACK');
            throw $e;
        }
    }
}
```

### `EventDispatcher.php`

```php
class EventDispatcher {
    public function dispatch(object $event): void {
        $hookName = $this->resolveHook($event); // 'cosiana/payment_verified'
        do_action($hookName, $event);
    }

    public function listen(string $eventClass, callable $listener): void {
        add_action($this->resolveHookFromClass($eventClass), $listener);
    }
}
```

> Wrap `do_action` → testable, dễ upgrade sang async queue sau này mà không cần sửa toàn bộ codebase.

---

## 7. Domain Layer — Entities & Value Objects

```
/includes/Domain/
├── Entities/
│   ├── Contract.php
│   ├── Invoice.php
│   ├── Payment.php
│   └── Reservation.php
│
└── ValueObjects/
    ├── Money.php               # Bất biến — tránh float precision bug
    ├── DateRange.php           # start_date + end_date, enforce start < end
    ├── ContractNo.php          # Enforce format CSN-YYYY-0001
    ├── PeriodType.php          # week / month / quarter / half_year / year
    └── PaymentStatus.php       # pending / verified / rejected
```

> Service nhận và trả **Entity / Value Object**, không dùng array thô.
> Entity enforce invariant ngay tại constructor — không cần validate lại ở nhiều nơi.

```php
// Ví dụ: Money Value Object
final class Money {
    public function __construct(
        private readonly int $amount, // Lưu theo đơn vị nhỏ nhất (đồng), tránh float
        private readonly string $currency = 'VND'
    ) {
        if ($amount < 0) {
            throw new \InvalidArgumentException('Amount cannot be negative');
        }
    }

    public function add(Money $other): self {
        return new self($this->amount + $other->amount, $this->currency);
    }

    public function format(): string {
        return number_format($this->amount) . ' ' . $this->currency;
    }
}
```

---

## 8. Modules (Domain Layer)

Mỗi module là một **đơn vị độc lập**, tự chứa toàn bộ thành phần của mình.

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
├── PaymentController.php        # Nhận request, validate nonce/capability
├── PaymentService.php           # Business logic nội bộ module
├── PaymentRepository.php        # Persist/query — chỉ bảng cosiana_payments
├── PaymentValidator.php         # Validate input trước khi vào service
├── PaymentServiceProvider.php   # Đăng ký binding DI
└── Views/
    ├── list.php
    └── detail.php
```

### Trách nhiệm từng layer

| Layer          | Được làm                                                    | Không được làm                                                    |
| -------------- | ----------------------------------------------------------- | ----------------------------------------------------------------- |
| Controller     | Nhận request, check nonce/cap, gọi **Cross-Module Service** | Gọi Module Service trực tiếp, gọi Repository                      |
| Module Service | Business logic nội bộ module, gọi Repository của mình       | Gọi Module Service khác, gọi Cross-Module Service, mở transaction |
| Repository     | Query/persist — chỉ bảng của module                         | Chứa logic, gọi service, mở transaction                           |
| Validator      | Validate và sanitize input                                  | Query DB để validate (dùng Service)                               |
| Views          | Render UI                                                   | Query DB, gọi service                                             |

> **Rule quan trọng:** `PaymentRepository` không được JOIN hay query `cosiana_invoices`.
> Nếu cần dữ liệu từ module khác → Cross-Module Service tổng hợp từ nhiều Module Service.

---

## 9. Cross-Module Services (Use-case Layer)

```
/includes/UseCases/
├── ContractLifecycleManager.php   # Create / renew / terminate contract
├── PaymentVerifierManager.php     # Verify payment + orchestration
├── InvoiceGenerator.php           # Sinh billing schedule tự động
├── AvailabilityManager.php        # Check & lock availability
├── PricingManager.php             # Tính giá theo kỳ, upgrade/downgrade
└── ReportManager.php              # Tổng hợp báo cáo
```

> Naming convention: Cross-Module Service dùng suffix `*Manager` hoặc `*UseCase`
> để phân biệt với Module Service dùng suffix `*Service`.

---

## 10. Query Layer (Report & Analytics)

```
/includes/Queries/
├── ContractQuery.php          # Filter, search, paginate contracts
├── PaymentQuery.php           # Filter payments theo period, status
├── RevenueReportQuery.php     # Tổng hợp doanh thu theo tháng/quý
└── AvailabilityQuery.php      # Check phòng trống theo date range

/includes/Filters/
├── ContractFilter.php
└── PaymentFilter.php
```

> Repository chỉ xử lý CRUD cơ bản.
> Query Layer xử lý filter phức tạp, report, analytics — tách riêng để Repository không phình to.

---

## 11. Audit Log

```
/includes/Services/
└── AuditLogService.php
```

```php
class AuditLogService {
    public function log(
        string $action,         // 'payment.verified', 'contract.terminated'
        string $entity,         // 'cosiana_payments'
        int    $entityId,
        array  $before,         // Snapshot trước khi thay đổi
        array  $after,          // Snapshot sau khi thay đổi
        int    $userId = 0,
    ): void { ... }
}
```

> Bắt buộc gọi `AuditLogService` trong Cross-Module Service cho các thao tác tài chính:
> payment verify, contract create/terminate, invoice adjustment.
> Đây là yêu cầu tối thiểu của ERP — không phải nice-to-have.

---

## 12. Events

```
/includes/Events/
├── PaymentVerified.php
├── ContractCreated.php
├── ContractTerminated.php
├── ContractRenewed.php
└── InvoiceOverdue.php
```

```php
// Dispatch trong Cross-Module Service
$this->events->dispatch(new PaymentVerified(
    paymentId:  $payment->id,
    invoiceId:  $payment->invoiceId,
    amount:     $payment->amount,
    verifiedBy: get_current_user_id(),
));

// Listener đăng ký trong ServiceProvider — không sửa Use-case
$this->events->listen(PaymentVerified::class, NotificationHandler::class);
$this->events->listen(PaymentVerified::class, DashboardCacheInvalidator::class);
```

---

## 13. Service Providers

```
/includes/Providers/
├── AppServiceProvider.php        # Core classes, Logger, EventDispatcher
├── DatabaseProvider.php          # TransactionManager, BaseRepository
└── ModuleServiceProvider.php     # Loop và load provider từng module
```

```php
// ModuleServiceProvider — không cần biết chi tiết từng module
foreach ($this->modules as $providerClass) {
    (new $providerClass($this->app))->register();
}

// Payment/PaymentServiceProvider.php
class PaymentServiceProvider extends ServiceProvider {
    public function register(): void {
        $this->app->singleton(PaymentRepository::class);
        $this->app->singleton(PaymentService::class);
    }
}
```

---

## 14. Admin Layer

```
/includes/Admin/
├── MenuManager.php
├── Tables/
│   ├── ContractsTable.php       # WP_List_Table
│   ├── PaymentsTable.php
│   └── InvoicesTable.php
└── Pages/
    ├── ContractPage.php         # Form tạo / sửa hợp đồng
    ├── PaymentPage.php          # Form nhập / verify payment
    └── InvoicePage.php
```

---

## 15. REST API Layer

```
/includes/API/
├── Routes.php                   # Đăng ký REST endpoints
└── Controllers/
    ├── ReservationApiController.php
    └── AvailabilityApiController.php
```

> **Admin vs REST API — boundary rõ ràng:**
>
> | Request source             | Entry point                                  |
> | -------------------------- | -------------------------------------------- |
> | Admin UI (WordPress)       | `Admin/Pages/*.php` → `Controller`           |
> | External (website booking) | `API/Controllers/*` → `Cross-Module Service` |
>
> Controller trong `Admin/` và `API/Controllers/` đều gọi cùng Cross-Module Service.
> **Không reuse Admin Controller cho REST endpoint** — hai context khác nhau về auth và response format.

---

## 16. Cron Jobs

```
/includes/Cron/
├── ExpireHolding.php     # Giải phóng reservation hết holding_exp
├── MarkOverdue.php       # Đánh dấu invoice quá due_date chưa paid
└── ContractExpiry.php    # Notify / auto-renew / expire contracts
```

---

## 17. Templates

```
/templates/
├── layout.php
├── header.php
├── footer.php
└── components/           # Shared UI — dùng ở nhiều module
    ├── alert.php
    ├── pagination.php
    └── status-badge.php
```

> **Rule View:** Chỉ module-specific → `Modules/{Module}/Views/`.
> Dùng lại ở ≥ 2 module → `/templates/components/`.

---

## 18. Tests

```
/tests/
├── Unit/
│   ├── Services/
│   │   ├── PricingManagerTest.php
│   │   └── PaymentVerifierManagerTest.php
│   ├── Domain/
│   │   ├── MoneyTest.php
│   │   └── DateRangeTest.php
│   └── Validators/
│       └── PaymentValidatorTest.php
└── Integration/
    ├── PaymentVerifyFlowTest.php
    └── ContractLifecycleFlowTest.php
```

> Ưu tiên test trước: `PaymentVerifierManager`, `PricingManager`, `AvailabilityManager`, và toàn bộ Value Objects.

---

## 19. Dependency Rules — Chốt cứng

### Flow duy nhất được phép

```
Controller
    ↓
Cross-Module Service (UseCase/Manager)    ← Transaction boundary
    ↓
Module Service
    ↓
Repository
```

### ✅ Được phép

```
Controller              → Cross-Module Service
Cross-Module Service    → Module Service
Module Service          → Repository (của chính module)
Cross-Module Service    → EventDispatcher
Cross-Module Service    → AuditLogService
Cross-Module Service    → TransactionManager
```

### ❌ Cấm tuyệt đối

```
Controller              → Module Service           (bỏ qua orchestration layer)
Controller              → Repository               (bỏ qua service layer)
Cross-Module Service    → Repository               (bỏ qua module service)
Cross-Module Service    → Cross-Module Service     (circular dependency)
Module Service          → Module Service           (gọi chéo module)
Repository              → Repository               (gọi chéo)
View / Template         → DB / Service             (query trong view)
Module Service          → Transaction              (sai transaction boundary)
```

---

## 20. Transaction Strategy

Transaction boundary **chỉ nằm tại Cross-Module Service**. Không ở Module Service, không ở Repository, không ở Controller.

```php
// UseCases/PaymentVerifierManager.php
public function verify(int $paymentId): void {
    return $this->tx->run(function () use ($paymentId) {

        $payment = $this->paymentService->markVerified($paymentId);
        $this->invoiceService->applyPayment($payment->invoiceId, $payment->amount);
        $this->ledgerService->appendEntry(LedgerEntry::fromPayment($payment));
        $this->auditLog->log('payment.verified', 'cosiana_payments', $payment->id, ...);

        // Dispatch SAU khi commit — EventDispatcher biết đợi transaction
        $this->events->dispatch(new PaymentVerified($payment));
    });
}
```

---

## 21. Idempotency & Concurrency

Bắt buộc thực hiện để tránh double payment / double verify:

**DB level:**

```sql
ALTER TABLE cosiana_payments
    ADD UNIQUE KEY uk_transaction_ref (transaction_ref),
    ADD COLUMN idempotency_key VARCHAR(64) NULL,
    ADD UNIQUE KEY uk_idempotency (idempotency_key);
```

**Application level:**

```php
// PaymentService.markVerified()
public function markVerified(int $paymentId): Payment {
    $payment = $this->repo->findOrFail($paymentId);

    if ($payment->isVerified()) {
        throw new PaymentAlreadyVerifiedException($paymentId);
    }

    // SELECT ... FOR UPDATE — row lock tránh race condition
    $this->repo->lockForUpdate($paymentId);

    return $this->repo->updateStatus($paymentId, PaymentStatus::VERIFIED);
}
```

**Idempotency key** (cho external API calls):

```php
// Client gửi idempotency_key — server check trước khi xử lý
if ($this->repo->existsByIdempotencyKey($request->idempotencyKey)) {
    return $this->repo->findByIdempotencyKey($request->idempotencyKey);
}
```

---

## 22. Error Handling Strategy

| Loại lỗi                      | Cách xử lý                            | Nơi bắt                           |
| ----------------------------- | ------------------------------------- | --------------------------------- |
| Business error (dự đoán được) | Throw `BusinessException`             | Controller — trả về UI message    |
| Validation error              | `Validator` trả về errors array       | Controller — trả về field errors  |
| Idempotency violation         | Throw `DuplicateTransactionException` | Controller — trả về 409           |
| System error                  | Throw `\RuntimeException`, log        | Controller — trả về generic error |

```php
// Controller pattern chuẩn
try {
    $this->paymentVerifier->verify($paymentId);
    Response::success('Thanh toán đã được xác minh.');
} catch (BusinessException $e) {
    Response::error($e->getMessage()); // Không log — đây là lỗi nghiệp vụ bình thường
} catch (\Throwable $e) {
    $this->logger->error('PaymentVerify failed', ['exception' => $e]);
    Response::error('Đã xảy ra lỗi hệ thống. Vui lòng thử lại.');
}
```

---

## 23. Security Checklist

| Hạng mục           | Cách thực hiện                                                             |
| ------------------ | -------------------------------------------------------------------------- |
| Nonce validation   | Tất cả form POST verify nonce trong `Request.php` trước khi vào Controller |
| Capability check   | `current_user_can()` tại Controller — không để ở View                      |
| Input sanitization | `Validator` layer — `sanitize_text_field`, `absint`, `wp_kses`             |
| No direct DB từ UI | Controller → Cross-Service → Module Service → Repository                   |
| Audit log          | Ghi log cho mọi thao tác tài chính qua `AuditLogService`                   |
| Idempotency        | `UNIQUE(transaction_ref)` + row lock trên payments                         |
| Sensitive data     | `id_number` (CCCD/Passport) — encrypt at rest                              |
| Log files          | Ngoài `public_html` hoặc block bằng `.htaccess`                            |

---

## 24. Naming Convention

| Type                  | Suffix / Format            | Ví dụ                      |
| --------------------- | -------------------------- | -------------------------- |
| Cross-Module Service  | `*Manager` hoặc `*UseCase` | `PaymentVerifierManager`   |
| Module Service        | `*Service`                 | `PaymentService`           |
| Repository            | `*Repository`              | `PaymentRepository`        |
| Query (report/filter) | `*Query`                   | `RevenueReportQuery`       |
| Controller (Admin)    | `*Controller`              | `PaymentController`        |
| Controller (API)      | `*ApiController`           | `ReservationApiController` |
| Event                 | Noun phrase (past tense)   | `PaymentVerified`          |
| Value Object          | Noun                       | `Money`, `DateRange`       |
| DB Table              | `cosiana_` + snake_case    | `cosiana_payments`         |
| DB Column             | snake_case                 | `paid_amount`              |
| Event hook            | `cosiana/` + snake_case    | `cosiana/payment_verified` |

---

## 25. Invariants — Không được vi phạm

```
1 unit tại 1 thời điểm     → chỉ 1 contract active
payment.verified           → immutable (không UPDATE amount)
ledger                     → append-only (không UPDATE / DELETE)
balance                    → tính realtime = total − SUM(verified payments)
contract active            → unit.status = occupied
transaction                → chỉ Cross-Module Service được mở
audit log                  → bắt buộc cho mọi thao tác tài chính
```

---

## 26. Request Flow — Payment Verify (full example)

```
PaymentController (Admin)
    │  check nonce + current_user_can('cosiana_verify_payment')
    ↓
PaymentVerifierManager          ← Cross-Module Service: transaction boundary
    │   TransactionManager.run()
    ├──→ PaymentService.markVerified()        ← Module Service
    │       └──→ PaymentRepository.lockForUpdate()
    │       └──→ PaymentRepository.updateStatus()
    │
    ├──→ InvoiceService.applyPayment()        ← Module Service
    │       └──→ InvoiceRepository.updateBalance()
    │
    ├──→ LedgerService.appendEntry()          ← Module Service
    │       └──→ LedgerRepository.insert()
    │
    ├──→ AuditLogService.log(...)
    │
    │   COMMIT
    │
    └──→ EventDispatcher.dispatch(PaymentVerified)
              ├── NotificationHandler
              └── DashboardCacheInvalidator
```

---

## 27. Mở rộng — Thêm module mới

```
1. Tạo /includes/Modules/{ModuleName}/
2. Tạo Controller, Service, Repository, Validator, ServiceProvider
3. Tạo Entity trong /includes/Domain/Entities/
4. Tạo Value Objects nếu cần trong /includes/Domain/ValueObjects/
5. Đăng ký ServiceProvider vào ModuleServiceProvider
6. Tạo migration mới (số tiếp theo) trong /database/Migrations/
7. Thêm menu vào MenuManager nếu cần UI
8. Định nghĩa Events nếu module phát sinh side effects
9. Viết Unit Test cho Service và Value Objects
```

---

## 28. Anti-Patterns

```
❌ Controller gọi Module Service trực tiếp
❌ Controller gọi Repository trực tiếp
❌ Cross-Module Service gọi Repository trực tiếp
❌ Cross-Module Service gọi Cross-Module Service khác
❌ Module Service gọi Module Service khác
❌ Repository gọi Repository khác
❌ Transaction trong Module Service hoặc Repository
❌ Logic trong View hoặc Template
❌ UPDATE hoặc DELETE trên cosiana_ledger
❌ UPDATE amount trên payment đã verified
❌ do_action() trực tiếp — dùng EventDispatcher
❌ array thô thay vì Entity/Value Object trong Service
❌ Reuse Admin Controller cho REST endpoint
❌ .env hoặc /logs/ accessible qua HTTP
❌ Query phức tạp (filter/report) trong Repository
```

---

## 29. Roadmap

| Tính năng                    | Mức độ                             | Ghi chú                                         |
| ---------------------------- | ---------------------------------- | ----------------------------------------------- |
| REST API                     | 🔴 Cần ngay nếu có website booking | Reservation module phụ thuộc vào đây            |
| Role-based permission        | 🟡 Trước khi build Admin UI        | Cần confirm với khách: Admin / Kế toán / Lễ tân |
| `cosiana_reservations` table | 🔴 Schema phải có                  | Không dùng contract draft thay thế              |
| Unit test coverage           | 🟡 Song song với development       | Ưu tiên: PaymentVerifierManager, PricingManager |
| Optimistic lock / Row lock   | 🟡 Trước khi go-live               | Tránh race condition trên payment               |
| Multi-property analytics     | 🟢 Phase 2                         | Dashboard tổng hợp                              |
| Notification system          | 🟢 Dùng Events layer sẵn có        | Email/SMS khi tới hạn                           |
| Async queue                  | 🟢 EventDispatcher đã sẵn sàng     | Upgrade sau khi có traffic                      |
