---
tags:
  - architecture
  - database
  - transactions
  - core
aliases:
  - Transaction Manager
  - Transactions
  - Savepoints
  - afterCommit
---

# TransactionManager

**File:** `includes/Core/Database/TransactionManager.php`
**Class:** `Cosiana\Core\Database\TransactionManager`

Provides **nested transaction support** on top of `$wpdb` using MySQL savepoints. All [[Architecture Overview#Use Case Layer|Use Cases]] use this via the inherited `UseCase::transactional()` helper.

---

## Why Nested Transactions?

WordPress's `$wpdb` exposes no native nesting — a second `START TRANSACTION` would silently commit the first. `TransactionManager` solves this by promoting inner transactions to **savepoints**, preserving full rollback semantics at any nesting depth.

---

## State

| Property | Type | Description |
|---|---|---|
| `$depth` | `int` | Current nesting level. `0` = no active transaction |
| `$afterCommitCallbacks` | `array<callable>` | Callbacks queued to run after the outermost commit |

---

## Core Methods

### `begin(): void`

```
depth === 0  →  START TRANSACTION
depth  >  0  →  SAVEPOINT cosiana_sp_{depth}
depth++
```

### `commit(): void`

```
depth--
depth === 0  →  COMMIT  →  flush afterCommit callbacks
depth  >  0  →  RELEASE SAVEPOINT cosiana_sp_{depth}
```

### `rollback(): void`

```
depth > 0   →  ROLLBACK TO SAVEPOINT cosiana_sp_{depth-1}   (inner)
depth === 1 →  ROLLBACK                                       (outermost)
depth--
```

### `afterCommit(callable $callback): void`

Queues a callback to run **only after the outermost transaction commits** (i.e., when `$depth` drops to `0`). If no transaction is active, the callback fires immediately.

Used by Use Cases to dispatch domain events without risk of the event handler reading uncommitted data:

```php
$this->transactionManager->afterCommit(
    fn() => $this->events->dispatch(new ContractActivated($contractId))
);
```

### `transaction(callable $callback): mixed`

The high-level convenience wrapper:

```php
public function transaction(callable $callback): mixed
{
    $this->begin();
    try {
        $result = $callback();
        $this->commit();
        return $result;
    } catch (\Throwable $e) {
        $this->rollback();
        throw $e;
    }
}
```

---

## Nesting Diagram

```mermaid
sequenceDiagram
    participant UC1 as UseCase (outer)
    participant UC2 as UseCase (inner)
    participant TM as TransactionManager
    participant DB as MySQL

    UC1->>TM: begin()          [depth: 0→1]
    DB-->>TM: START TRANSACTION
    UC1->>UC2: calls inner operation
    UC2->>TM: begin()          [depth: 1→2]
    DB-->>TM: SAVEPOINT cosiana_sp_1
    UC2->>TM: commit()         [depth: 2→1]
    DB-->>TM: RELEASE SAVEPOINT cosiana_sp_1
    UC1->>TM: commit()         [depth: 1→0]
    DB-->>TM: COMMIT
    TM->>TM: flush afterCommit callbacks
    Note over TM: Domain events fire here
```

---

## Rollback Scenarios

```mermaid
sequenceDiagram
    participant UC as UseCase
    participant TM as TransactionManager
    participant DB as MySQL

    UC->>TM: begin()            [depth: 0→1]
    DB-->>TM: START TRANSACTION
    UC->>TM: begin()            [depth: 1→2]
    DB-->>TM: SAVEPOINT cosiana_sp_1
    Note over UC: Exception thrown in inner work
    UC->>TM: rollback()         [depth: 2→1]
    DB-->>TM: ROLLBACK TO SAVEPOINT cosiana_sp_1
    Note over UC: Outer UC can decide: rethrow or continue
    UC->>TM: rollback()         [depth: 1→0]
    DB-->>TM: ROLLBACK
    Note over TM: afterCommit callbacks are discarded
```

> **Important:** If the outermost transaction rolls back, all queued `afterCommit` callbacks are **discarded** — domain events will not fire. This prevents ghost notifications for data that was never persisted.

---

## afterCommit Flush Sequence

```php
private function flushAfterCommitCallbacks(): void
{
    // snapshot to allow callbacks to queue new callbacks
    $callbacks = $this->afterCommitCallbacks;
    $this->afterCommitCallbacks = [];

    foreach ($callbacks as $callback) {
        $callback();
    }
}
```

Called unconditionally inside `commit()` when `$depth` reaches `0`.

---

## Usage in Use Cases

All Use Cases extend the `UseCase` base class which holds a `TransactionManager` reference:

```php
abstract class UseCase
{
    public function __construct(
        protected TransactionManager     $tm,
        protected EventDispatcherInterface $events,
    ) {}

    protected function transactional(callable $work): mixed
    {
        return $this->tm->transaction($work);
    }
}
```

Concrete use case example:

```php
class ContractLifecycleManager extends UseCase
{
    public function activate(int $contractId): void
    {
        $this->transactional(function () use ($contractId) {
            $this->contractService->activate($contractId);
            $this->invoiceGenerator->generateFirstInvoice($contractId);
            $this->tm->afterCommit(
                fn() => $this->events->dispatch(new ContractActivated($contractId))
            );
        });
        // ContractActivated fires here, after full commit
    }
}
```

---

## Savepoint Naming

Savepoints follow the pattern `cosiana_sp_{depth}` where `$depth` is the value **before** incrementing on `begin()`:

| Nesting level | Savepoint name |
|---|---|
| 1st nested (depth was 1) | `cosiana_sp_1` |
| 2nd nested (depth was 2) | `cosiana_sp_2` |
| N-th nested | `cosiana_sp_N` |

---

## Cross-Reference

- [[Architecture Overview]] — Unit of Work pattern entry
- [[ServiceProvider]] — bound as singleton in `DatabaseServiceProvider`
- [[Plugin Lifecycle]] — created during bootstrap, before any use case runs
