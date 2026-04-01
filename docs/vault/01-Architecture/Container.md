---
tags:
  - architecture
  - di
  - container
  - core
aliases:
  - IoC Container
  - DI Container
  - Dependency Injection
---

# Container

**File:** `includes/Core/Container.php`
**Class:** `Cosiana\Core\Container`

The plugin's custom **IoC / Dependency Injection container**. No external library — self-built on top of PHP's `ReflectionClass`. All bindings are registered by [[ServiceProvider|service providers]] during bootstrap.

---

## Overview

```mermaid
graph LR
    B["bind(abstract, factory)"]
    SI["singleton(abstract, factory)"]
    IN["instance(abstract, object)"]
    M["make(abstract)"]

    B --> M
    SI --> M
    IN --> M
    M -->|"resolves via"| R["Reflection auto-wire"]

    style M fill:#4a6fa5,color:#fff
    style R fill:#5a5a5a,color:#fff
```

The container is accessed globally via the `App` singleton but is otherwise passed by constructor injection throughout the codebase.

---

## Storage Properties

| Property | Type | Purpose |
|---|---|---|
| `$bindings` | `array<string, callable>` | Regular (transient) factory closures |
| `$singletons` | `array<string, callable>` | Singleton factory closures (built once) |
| `$instances` | `array<string, object>` | Already-resolved singleton instances |
| `$resolving` | `array<string, bool>` | Circular dependency guard |

---

## Binding Methods

### `bind(string $abstract, callable $factory): void`

Registers a **transient** binding. Each call to `make()` invokes the factory anew and returns a fresh instance.

```php
$container->bind(MyInterface::class, fn(Container $c) => new MyImpl(
    $c->make(Dep::class)
));
```

### `singleton(string $abstract, callable $factory): void`

Registers a **singleton** binding. The factory is called **once**; subsequent `make()` calls return the cached instance.

```php
$container->singleton(ContractService::class, fn(Container $c) => new ContractService(
    $c->make(ContractRepository::class),
    $c->make(AuditLogService::class)
));
```

> **Convention:** All bindings in `ModuleServiceProvider` use `singleton()`. See [[ServiceProvider]] for the full registration list.

### `instance(string $abstract, object $instance): void`

Stores a **pre-built** object directly, bypassing any factory. Useful for objects created before the container exists (e.g., `$wpdb`).

```php
$container->instance(\wpdb::class, $GLOBALS['wpdb']);
```

---

## Resolution — `make(string $abstract): mixed`

Resolution follows this priority order:

```
1. $instances   → already-built object, return immediately
2. $singletons  → call factory once, cache in $instances, return
3. $bindings    → call factory, return fresh instance (no cache)
4. auto-wire    → ReflectionClass::getConstructor() → resolve each param
```

```mermaid
flowchart TD
    A["make(abstract)"] --> B{in $instances?}
    B -->|yes| Z["return cached instance"]
    B -->|no| C{in $singletons?}
    C -->|yes| D["call factory(container)"]
    D --> E["store in $instances"]
    E --> Z
    C -->|no| F{in $bindings?}
    F -->|yes| G["call factory(container)"]
    G --> Z
    F -->|no| H["ReflectionClass(abstract)"]
    H --> I["getConstructor() params"]
    I --> J["resolve each param recursively"]
    J --> K["new abstract(...resolvedParams)"]
    K --> Z

    style Z fill:#5a8a6a,color:#fff
```

---

## Auto-Wiring Rules

When no explicit binding exists, the container inspects the constructor via reflection and resolves each parameter:

| Parameter Situation | Resolution Strategy |
|---|---|
| Type-hint is `\wpdb` | Return `$GLOBALS['wpdb']` directly |
| Type-hint is a class/interface | `make(typehint)` recursively |
| Scalar param **with** default value | Use the default value |
| Scalar param **without** default value | Throw `RuntimeException` |
| No constructor / no params | `new ClassName()` directly |

---

## Circular Dependency Detection

The `$resolving` map acts as a **resolution stack guard**:

```php
// Pseudocode inside make()
if (isset($this->resolving[$abstract])) {
    throw new RuntimeException(
        "Circular dependency detected while resolving {$abstract}"
    );
}
$this->resolving[$abstract] = true;
try {
    $result = $this->build($abstract);
} finally {
    unset($this->resolving[$abstract]);
}
return $result;
```

This catches direct (`A → A`) and indirect (`A → B → A`) cycles and throws a descriptive exception immediately rather than causing infinite recursion.

---

## Full Resolution Example

Given these classes:

```php
class ContractRepository extends AbstractRepository { /* ... */ }

class AuditLogService {
    public function __construct(
        private AuditLogRepository $repo
    ) {}
}

class ContractService {
    public function __construct(
        private ContractRepository $contracts,
        private AuditLogService    $audit
    ) {}
}
```

Calling `$container->make(ContractService::class)` with no explicit bindings triggers auto-wiring:

```
make(ContractService)
  → reflect constructor → [ContractRepository, AuditLogService]
  → make(ContractRepository)
      → reflect constructor → [\wpdb]
      → returns $GLOBALS['wpdb']
      → new ContractRepository($wpdb)  ✓
  → make(AuditLogService)
      → reflect constructor → [AuditLogRepository]
      → make(AuditLogRepository)
          → new AuditLogRepository($wpdb)  ✓
      → new AuditLogService($auditRepo)  ✓
  → new ContractService($contractRepo, $auditService)  ✓
```

In practice, all these are registered as singletons in [[ServiceProvider]], so the factory closures are used instead of pure auto-wiring.

---

## Usage in Controllers (Lazy Resolution)

The [[Router]] stores only the **class name** string, resolving it lazily when the page callback fires:

```php
// Router stores:
'callback' => fn() => $container->make(ContractController::class)->index()

// Container resolves ContractController and ALL its deps on first page load.
```

---

## Cross-Reference

- [[ServiceProvider]] — registers all bindings into this container
- [[Architecture Overview]] — where the container fits in the full stack
- [[Plugin Lifecycle]] — when the container is created and populated
