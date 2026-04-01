---
tags:
  - cosiana
  - architecture
  - repositories
  - database
aliases:
  - AbstractRepository
  - Repository Base Class
  - Base Repository
---

# AbstractRepository

> **Namespace**: `Cosiana\Core\Database`
> **File**: `includes/Core/Database/AbstractRepository.php`
> **Extended by**: all 11 concrete repositories in `includes/Repositories/`

`AbstractRepository` is the single persistence base for the entire plugin. It wraps `$wpdb`, standardises table-name construction, and provides a full set of CRUD + pagination operations. Subclasses implement one abstract method — `tableName()` — and optionally apply the `SoftDeletes` trait to change deletion semantics.

---

## Table name construction

```php
public function __construct(\wpdb $wpdb, string $tablePrefix)
{
    $this->wpdb  = $wpdb;
    $this->table = $wpdb->prefix . $tablePrefix . $this->tableName();
}
```

The DI container injects `$tablePrefix = 'cosiana_'`. With the default WordPress `$wpdb->prefix = 'wp_'`:

```
$this->table = 'wp_' . 'cosiana_' . $this->tableName()
            = 'wp_cosiana_{tableName}'
```

Subclasses define `tableName()`:

```php
// ContractRepository
protected function tableName(): string { return 'contracts'; }
// → table = 'wp_cosiana_contracts'
```

---

## Method reference

### Fetch single row

| Method | Signature | SQL pattern | Returns |
|---|---|---|---|
| `find` | `(int $id): ?array` | `SELECT * WHERE id = %d` | `array<string,mixed>\|null` |
| `findOrFail` | `(int $id): array` | Calls `find()`; throws `EntityNotFoundException` if null | `array<string,mixed>` |
| `findOneBy` | `(string $col, mixed $val): ?array` | `SELECT * WHERE {col} = %s LIMIT 1` | `array<string,mixed>\|null` |

### Fetch multiple rows

| Method | Signature | SQL pattern | Returns |
|---|---|---|---|
| `findBy` | `(string $col, mixed $val): array` | `SELECT * WHERE {col} = %s` | `array<int, array<string,mixed>>` |
| `all` | `(array $args = []): array` | `SELECT * WHERE 1=1 [+ where/search/orderby/limit/offset]` | `array<int, array<string,mixed>>` |

#### `all()` args shape

```php
$args = [
    'where'          => ['status' => 'active'],        // AND col = val (NULL → IS NULL)
    'search'         => 'Nguyen',                       // LIKE %s across search_columns
    'search_columns' => ['name', 'phone'],
    'orderby'        => 'created_at',
    'order'          => 'DESC',                         // defaults to DESC if not 'ASC'
    'limit'          => 20,
    'offset'         => 0,
];
```

### Write operations

| Method | Signature | SQL | Returns |
|---|---|---|---|
| `insert` | `(array $data): int` | `$wpdb->insert()` | `lastInsertId` or throws `RuntimeException` |
| `update` | `(int $id, array $data): bool` | `$wpdb->update()` | `true\|false` |
| `delete` | `(int $id): bool` | `$wpdb->delete()` (hard DELETE) | `true\|false` |
| `deleteMany` | `(int[] $ids): int` | `DELETE … WHERE id IN (…)` | rows affected |

> `delete()` and `deleteMany()` are **overridden** by `SoftDeletes` — see below.

### Aggregate / existence

| Method | Signature | SQL | Returns |
|---|---|---|---|
| `exists` | `(int $id): bool` | `SELECT COUNT(*) WHERE id = %d` | `bool` |
| `count` | `(array $where = []): int` | `SELECT COUNT(*) WHERE 1=1 [+ where]` | `int` |

### Pagination

```php
public function paginate(int $perPage, int $currentPage, array $args = []): array
// Returns: ['items' => array<...>, 'total' => int]
```

Internally calls `all()` with `limit + offset` and a separate `COUNT(*)` query (using the same `where` + `search` filters). Used by all `WP_List_Table` subclasses.

### Utility

| Method | Returns |
|---|---|
| `getTable(): string` | Fully-qualified table name |
| `getWpdb(): \wpdb` | The injected wpdb instance |
| `sanitizeColumnName(string): string` | Strips non-`[a-zA-Z0-9_]` chars; used internally before dynamic column interpolation |

---

## SQL safety

All queries with user-supplied values go through `$wpdb->prepare()`:

```php
$query = $this->wpdb->prepare(
    "SELECT * FROM {$this->table} WHERE id = %d",
    $id,
);
```

Column names are sanitised via `sanitizeColumnName()` before interpolation into queries. Table names are never user-supplied — they are composed from the hardcoded `tableName()` result.

---

## SoftDeletes trait

**File**: `includes/Core/Database/SoftDeletes.php`

A PHP trait that overrides several `AbstractRepository` methods to add `deleted_at IS NULL` filters and change `delete()` to a soft-delete `UPDATE`.

### Overridden methods

| Method | Hard-delete behaviour | Soft-delete behaviour |
|---|---|---|
| `find()` | `WHERE id = %d` | `WHERE id = %d AND deleted_at IS NULL` |
| `findOrFail()` | via `find()` | via soft `find()` |
| `findOneBy()` | `WHERE col = %s LIMIT 1` | `WHERE col = %s AND deleted_at IS NULL LIMIT 1` |
| `findBy()` | `WHERE col = %s` | `WHERE col = %s AND deleted_at IS NULL` |
| `all()` | passes `$args` as-is | injects `$args['where']['deleted_at'] = null` |
| `count()` | `WHERE 1=1` conditions | injects `$where['deleted_at'] = null` |
| `exists()` | `WHERE id = %d` | `WHERE id = %d AND deleted_at IS NULL` |
| `delete()` | `DELETE FROM … WHERE id = ?` | `UPDATE … SET deleted_at = now() WHERE id = ?` |
| `deleteMany()` | `DELETE … WHERE id IN (…)` | `UPDATE … SET deleted_at = now() WHERE id IN (…) AND deleted_at IS NULL` |

### Additional methods added by SoftDeletes

| Method | Signature | Description |
|---|---|---|
| `forceDelete` | `(int $id): bool` | Hard `DELETE` — bypasses soft-delete |
| `restore` | `(int $id): bool` | `UPDATE SET deleted_at = NULL` |
| `findWithTrashed` | `(int $id): ?array` | `SELECT * WHERE id = %d` — includes soft-deleted rows |

---

## Repositories and soft-delete status

| Repository | Table | SoftDeletes |
|---|---|---|
| `PropertyRepository` | `wp_cosiana_properties` | Yes |
| `RoomTypeRepository` | `wp_cosiana_room_types` | Yes |
| `UnitRepository` | `wp_cosiana_units` | Yes |
| `TenantRepository` | `wp_cosiana_tenants` | Yes |
| `ReservationRepository` | `wp_cosiana_reservations` | Yes |
| `ContractRepository` | `wp_cosiana_contracts` | Yes |
| `InvoiceRepository` | `wp_cosiana_invoices` | Yes |
| `PaymentRepository` | `wp_cosiana_payments` | Yes |
| `TransferRepository` | `wp_cosiana_transfers` | Yes |
| `LedgerRepository` | `wp_cosiana_ledger` | **No** (append-only, never deleted) |
| `AuditLogRepository` | `wp_cosiana_audit_log` | **No** (immutable records) |

---

## Concrete repository extras

Beyond the base methods, concrete repositories add domain-specific queries. Common examples:

| Repository | Extra method | Purpose |
|---|---|---|
| `ContractRepository` | `hasOverlappingContract(unitId, start, end)` | Overlap check for bookings |
| `ContractRepository` | `hasActiveContract(unitId)` | Transfer destination validation |
| `ContractRepository` | `getNextSequence(year)` | Contract number auto-increment |
| `ContractRepository` | `atomicIncreaseRefundable(id, amount)` | `UPDATE SET refundable_amount = refundable_amount + ?` |
| `ContractRepository` | `atomicDecreaseRefundable(id, amount)` | Atomic decrement |
| `InvoiceRepository` | `getNextSequence(yearMonth)` | Invoice number auto-increment |
| `InvoiceRepository` | `findOverdue()` | `WHERE status IN (pending,partial) AND due_date < today` |
| `InvoiceRepository` | `findForUpdate(id)` | `SELECT … FOR UPDATE` — acquires row lock |
| `InvoiceRepository` | `updatePaidAmount(id, amount, status)` | Atomic paid_amount + status update |
| `InvoiceRepository` | `increaseDepositApplied(id, amount)` | `UPDATE SET deposit_applied_amount = deposit_applied_amount + ?` |
| `InvoiceRepository` | `updateStatus(id, status)` | Status-only update |
| `InvoiceRepository` | `findByContractId(contractId)` | All invoices for a contract |
| `PaymentRepository` | `findForVerification(id)` | `SELECT … FOR UPDATE` on payment row |
| `PaymentRepository` | `findByIdempotencyKey(key)` | Idempotency lookup |
| `PaymentRepository` | `sumVerifiedByInvoiceId(invoiceId)` | `SUM(amount) WHERE status='verified'` |
| `LedgerRepository` | `getBalance(entityType, entityId)` | `SUM(credit) - SUM(debit)` |
| `LedgerRepository` | `findByEntity(entityType, entityId)` | All entries for an entity |

---

## Return type convention

All methods return `array<string, mixed>` (associative arrays from `$wpdb->get_row(…, ARRAY_A)`), never entity objects. Callers at the Service layer are responsible for casting columns to appropriate PHP types (e.g. `(int) $row['rent_amount']`).

---

## Cross-reference

- [[Services Overview]] — services that consume repositories
- [[UseCases Overview]] — transaction boundary wrapping repository calls
- [[Validation Rules]] — data is validated before reaching the repository
- [[Architecture Overview]] — full layer diagram
