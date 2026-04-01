---
tags:
  - domain
  - value-objects
aliases:
  - Value Objects
  - VOs
---

# Value Objects

All value objects live in `includes/Domain/ValueObjects/`.
They are **immutable** — operations return new instances.
Equality is by value, not by reference.

---

## Money

**File:** `includes/Domain/ValueObjects/Money.php`
**Namespace:** `Cosiana\Domain\ValueObjects`

Represents a monetary amount in Vietnamese Dong. The amount is stored as a
plain `int` (no decimals — VND has no sub-unit in practice).
Two `readonly` public properties enable direct access without getters.

```php
final class Money {
    public readonly int    $amount;
    public readonly string $currency;  // always 'VND'
}
```

### Factory

| Factory | Notes |
|---|---|
| `new Money(int $amount, string $currency = 'VND')` | Primary constructor |
| `Money::zero(string $currency = 'VND')` | Returns `Money(0)` |

### Operations

All arithmetic operations return a **new** `Money` instance.

| Method | Signature | Notes |
|---|---|---|
| `add` | `add(Money $other): self` | Currency must match |
| `subtract` | `subtract(Money $other): self` | Currency must match; throws if result `< 0` |
| `multiply` | `multiply(int\|float $factor): self` | Result is `(int) round(amount × factor)` |
| `isZero` | `isZero(): bool` | `amount === 0` |
| `greaterThan` | `greaterThan(Money $other): bool` | Currency must match |
| `equals` | `equals(Money $other): bool` | Both `amount` and `currency` must match |
| `format` | `format(): string` | e.g. `"5.000.000 VND"` |

### Constraints

| Constraint | Exception |
|---|---|
| `amount >= 0` | `\InvalidArgumentException` — negative amounts rejected at construction |
| `subtract` result `< 0` | `\InvalidArgumentException` — cannot produce negative money |
| Currency mismatch in `add` / `subtract` / `greaterThan` | `\InvalidArgumentException` |

### Usage examples

```php
$rent    = new Money(5_000_000);          // 5,000,000 VND
$deposit = new Money(10_000_000);
$total   = $rent->add($deposit);          // Money(15_000_000)
$balance = $deposit->subtract($rent);     // Money(5_000_000)
$quarterly = $rent->multiply(3);          // Money(15_000_000)
echo $total->format();                    // "15.000.000 VND"
```

---

## DateRange

**File:** `includes/Domain/ValueObjects/DateRange.php`
**Namespace:** `Cosiana\Domain\ValueObjects`

An inclusive date interval with an immutable start and end.
Both boundaries are `DateTimeImmutable` exposed as `readonly` public properties.

```php
final class DateRange {
    public readonly DateTimeImmutable $start;
    public readonly DateTimeImmutable $end;
}
```

### Factory

| Factory | Notes |
|---|---|
| `new DateRange(DateTimeImmutable $start, DateTimeImmutable $end)` | Primary constructor |
| `DateRange::fromStrings(string $start, string $end)` | Parses via `new DateTimeImmutable($str)` |

### Methods

| Method | Signature | Notes |
|---|---|---|
| `overlaps` | `overlaps(DateRange $other): bool` | `start < other.end && other.start < end` |
| `contains` | `contains(DateTimeImmutable $date): bool` | `start <= date <= end` |
| `days` | `days(): int` | `$start->diff($end)->days` |
| `months` | `months(): int` | `(years × 12) + months` component of diff |
| `equals` | `equals(DateRange $other): bool` | Both boundaries equal |

### Constraints

| Constraint | Exception |
|---|---|
| `start < end` (strict) | `\InvalidArgumentException` — equal dates are also rejected |

### Usage notes

`months()` is used by `Contract::calculateTotalRent()` to pro-rate rent.
A range shorter than a full calendar month returns `0` months — the use-case
layer applies a minimum multiplier of `1` to avoid zero-rent invoices.

---

## ContractNo

**File:** `includes/Domain/ValueObjects/ContractNo.php`
**Namespace:** `Cosiana\Domain\ValueObjects`

A strongly-typed, validated contract number. Exposes its string value as a
`readonly` public property and implements `__toString()` for seamless use in
string contexts.

```php
final class ContractNo {
    public readonly string $value;  // e.g. "CSN-2025-0042"
}
```

### Pattern

```
CSN-YYYY-NNNN
     ^^^^  ^^^^
     year  zero-padded sequence (0001–9999)
```

Regex: `/^CSN-\d{4}-\d{4}$/`

### Factory

| Factory | Notes |
|---|---|
| `new ContractNo(string $value)` | Validates against regex; throws on mismatch |
| `ContractNo::generate(int $year, int $sequence)` | Formats as `sprintf('CSN-%04d-%04d', $year, $sequence)` |

### Methods

| Method | Returns | Notes |
|---|---|---|
| `year()` | `int` | Extracts `YYYY` segment |
| `sequence()` | `int` | Extracts `NNNN` segment |
| `__toString()` | `string` | Returns `$value` |

### Constraints

- Pattern mismatch throws `\InvalidArgumentException`

---

## PaymentStatus

**File:** `includes/Domain/ValueObjects/PaymentStatus.php`
**Namespace:** `Cosiana\Domain\ValueObjects`

A PHP 8.1 backed enum representing the lifecycle of a [[Entities#Payment|Payment]].

```php
enum PaymentStatus: string {
    case Pending  = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
}
```

### State Machine

```mermaid
stateDiagram-v2
    direction LR
    [*]     --> Pending
    Pending --> Verified : canTransitionTo(Verified)
    Pending --> Rejected : canTransitionTo(Rejected)
    Verified --> [*]
    Rejected --> [*]
```

`Verified` and `Rejected` are **terminal** — once reached, no further
transition is permitted.

### Methods

| Method | Signature | Notes |
|---|---|---|
| `label` | `label(): string` | Translatable UI label via `__(...)` |
| `canTransitionTo` | `canTransitionTo(PaymentStatus $target): bool` | Returns `true` only from `Pending` to `Verified` or `Rejected` |

### Transition table

| From | To | Allowed |
|---|---|---|
| `Pending` | `Verified` | ✅ |
| `Pending` | `Rejected` | ✅ |
| `Verified` | anything | ❌ |
| `Rejected` | anything | ❌ |

---

## PeriodType

**File:** `includes/Domain/ValueObjects/PeriodType.php`
**Namespace:** `Cosiana\Domain\ValueObjects`

A PHP 8.1 backed enum for billing-period granularity.
Used when generating recurring rent invoices to determine how many months a
single invoice covers.

```php
enum PeriodType: string {
    case Week     = 'week';
    case Month    = 'month';
    case Quarter  = 'quarter';
    case HalfYear = 'half_year';
    case Year     = 'year';
}
```

### Methods

| Method | Signature | Notes |
|---|---|---|
| `label` | `label(): string` | Translatable UI label |
| `months` | `months(): int` | Number of calendar months the period spans |

### Period table

| Case | Backing value | `months()` | Duration |
|---|---|---|---|
| `Week` | `'week'` | `0` | 7 days |
| `Month` | `'month'` | `1` | 1 month |
| `Quarter` | `'quarter'` | `3` | 3 months |
| `HalfYear` | `'half_year'` | `6` | 6 months |
| `Year` | `'year'` | `12` | 12 months |

> **Note:** `Week` returns `months() === 0`. Invoice generation logic must handle
> this case (days-based calculation) rather than falling back to the month multiplier.

---

## See also

- [[Entities]] — entities that embed these value objects
- [[Entity Relationship Diagram]] — structural overview
- [[Policies]] — policies that operate on value-typed data
