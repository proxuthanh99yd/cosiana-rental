---
tags:
  - cosiana
  - architecture
  - validation
  - domain
aliases:
  - Validation
  - Validation System
  - Rules
---

# Validation Rules

> **Namespace**: `Cosiana\Core\Validation`
> **Path**: `includes/Core/Validation/`

The validation system is a lightweight, composable rule engine. It is used exclusively at the **Service layer** — every public `create()` and `update()` method constructs a `Validator`, passes its field → rule map, and calls `validate($data)` before touching the database.

---

## Class: `Validator`

**File**: `includes/Core/Validation/Validator.php`

### Constructor

```php
/**
 * @param array<string, RuleInterface[]> $rules
 */
public function __construct(array $rules)
```

Accepts a map of `field name → array of rule objects`. Rules are evaluated in the order they are listed per field.

### `validate(array $data): array`

```php
/**
 * @throws ValidationException  On first failed field batch.
 * @return array<string, mixed> Whitelisted validated data (intersect_key with rules).
 */
public function validate(array $data): array
```

**Algorithm**:

1. Iterates every declared field.
2. For each field, iterates its rules calling `$rule->passes($field, $value, $data)`.
3. On failure, appends `$rule->message($field)` to `$this->errors[$field]`.
4. After all fields: if `$errors` is non-empty → throws `ValidationException($errors)`.
5. Returns `array_intersect_key($data, $this->rules)` — **only declared fields are returned**, unknown keys are stripped.

### `fails(array $data): bool`

Runs `validate()` and catches the exception, returning `true` on failure. Does not throw.

### `getErrors(): array<string, string[]>`

Returns accumulated errors from the last `validate()` / `fails()` call.

---

## Interface: `RuleInterface`

**File**: `includes/Core/Validation/Rules/RuleInterface.php`

```php
interface RuleInterface
{
    public function passes(string $field, mixed $value, array $data): bool;
    public function message(string $field): string;
}
```

`$data` (full input array) is passed to `passes()` to allow cross-field rules such as `DateRangeRule`.

---

## Rule catalogue

### 1. `RequiredRule`

**File**: `includes/Core/Validation/Rules/RequiredRule.php`

| Behaviour | Detail |
|---|---|
| Fails when | `$value === null` |
| Fails when | `is_string($value) && trim($value) === ''` |
| Passes | Any other non-null, non-blank value |
| Constructor | None |

```php
'name' => [new RequiredRule()]
```

---

### 2. `NumericRule`

**File**: `includes/Core/Validation/Rules/NumericRule.php`

| Behaviour | Detail |
|---|---|
| Fails when | `!is_numeric($value)` |
| Fails when | `$min !== null && (float) $value < $min` |
| Constructor | `__construct(?int $min = null)` |

```php
'rent_amount'    => [new RequiredRule(), new NumericRule(min: 1)]
'deposit_amount' => [new RequiredRule(), new NumericRule(min: 0)]
```

Used for all VND money fields (integer, no decimals) and all FK ID fields.

---

### 3. `EmailRule`

**File**: `includes/Core/Validation/Rules/EmailRule.php`

| Behaviour | Detail |
|---|---|
| Skips when | `$value === null \|\| $value === ''` (optional field) |
| Validates with | `filter_var($value, FILTER_VALIDATE_EMAIL)` |
| Constructor | None |

```php
'email' => [new EmailRule()]
```

---

### 4. `MaxLengthRule`

**File**: `includes/Core/Validation/Rules/MaxLengthRule.php`

| Behaviour | Detail |
|---|---|
| Skips when | `$value === null` (optional field) |
| Fails when | `mb_strlen((string) $value) > $max` |
| Constructor | `__construct(int $max)` |

```php
'notes' => [new MaxLengthRule(max: 500)]
```

Uses `mb_strlen` for correct multibyte (Vietnamese) character counting.

---

### 5. `InArrayRule`

**File**: `includes/Core/Validation/Rules/InArrayRule.php`

| Behaviour | Detail |
|---|---|
| Fails when | `!in_array($value, $allowed, true)` (strict comparison) |
| Constructor | `__construct(array $allowed)` |

```php
'method'     => [new RequiredRule(), new InArrayRule(['cash', 'bank_transfer'])]
'price_type' => [new RequiredRule(), new InArrayRule(['monthly', 'daily'])]
```

---

### 6. `DateRangeRule`

**File**: `includes/Core/Validation/Rules/DateRangeRule.php`

Cross-field rule: validates that the value of `$endField` is strictly after `$startField`.

| Behaviour | Detail |
|---|---|
| Fails when | Either start or end is `null` |
| Fails when | `$startDate >= $endDate` (not strictly before) |
| Fails when | Either date string is unparseable by `DateTimeImmutable` |
| Constructor | `__construct(string $startField = 'start_date', string $endField = 'end_date')` |

```php
// Applied to the end_date field; reads start_date from $data context:
'end_date' => [new RequiredRule(), new DateRangeRule()]

// Custom field names:
'end_date' => [new DateRangeRule(startField: 'lease_start', endField: 'lease_end')]
```

> **Context injection**: `passes(field, value, $data)` receives the full `$data` array. `DateRangeRule` reads `$data[$this->startField]` from it — this is the canonical pattern for cross-field validation.

---

### 7. `ExistsRule`

**File**: `includes/Core/Validation/Rules/ExistsRule.php`

Database presence check. Verifies that the given value exists in the specified table/column.

| Behaviour | Detail |
|---|---|
| Fails when | `COUNT(*) === 0` for the given value |
| Constructor | `__construct(\wpdb $wpdb, string $table, string $column = 'id')` |
| SQL | `SELECT COUNT(*) FROM {table} WHERE {column} = %s` |

```php
'property_id' => [new ExistsRule($wpdb, $wpdb->prefix . 'cosiana_properties')]
```

> Most services use `Repository::exists()` directly instead of this rule, reserving `ExistsRule` for inline Validator definitions.

---

### 8. `UniqueRule`

**File**: `includes/Core/Validation/Rules/UniqueRule.php`

Uniqueness check. Fails if the value already exists in the column, with an optional "except this ID" escape hatch for update operations.

| Behaviour | Detail |
|---|---|
| Fails when | Another row with the same value exists |
| Passes on update | If the only matching row has `id = $exceptId` |
| Constructor | `__construct(string $table, string $column, ?int $exceptId = null)` |
| SQL | `SELECT COUNT(*) FROM {table} WHERE {column} = %s [AND id != %d]` |
| Note | Uses `global $wpdb` internally |

```php
// Create:
'contract_no' => [new UniqueRule('wp_cosiana_contracts', 'contract_no')]

// Update (exclude self):
'contract_no' => [new UniqueRule('wp_cosiana_contracts', 'contract_no', exceptId: $id)]
```

---

## Class: `ValidationException`

**File**: `includes/Core/Validation/ValidationException.php`

Extends `BusinessException`, carries per-field error arrays, HTTP 422.

```php
class ValidationException extends BusinessException
{
    public function __construct(array $errors)
    {
        // errors: array<string, string[]>
        parent::__construct($firstMessage, 'VALIDATION_ERROR', 422);
    }
}
```

| Property | Value |
|---|---|
| HTTP status | `422` (passed as `$code` to `RuntimeException`) |
| Error code | `VALIDATION_ERROR` |
| `getErrors()` | `array<string, string[]>` — field-keyed message arrays |
| `toArray()` | `['error_code' => ..., 'message' => ..., 'errors' => [...]]` |

### Exception hierarchy

```
\RuntimeException
  └── BusinessException          (http=400, code=BUSINESS_ERROR)
        └── ValidationException  (http=422, code=VALIDATION_ERROR)
```

`BusinessException` stores the HTTP status as the `RuntimeException` `$code` parameter. AJAX handlers in `AbstractController` read `$e->getCode()` to set the HTTP response status.

---

## Usage pattern in services

```php
private function validateCreate(array $data): array
{
    $validator = new Validator([
        'unit_id'        => [new RequiredRule(), new NumericRule(min: 1)],
        'tenant_id'      => [new RequiredRule(), new NumericRule(min: 1)],
        'start_date'     => [new RequiredRule()],
        'end_date'       => [new RequiredRule(), new DateRangeRule()],
        'rent_amount'    => [new RequiredRule(), new NumericRule(min: 1)],
        'deposit_amount' => [new RequiredRule(), new NumericRule(min: 0)],
    ]);

    return $validator->validate($data);  // throws ValidationException or returns clean array
}

public function create(array $data): int
{
    $validated = $this->validateCreate($data);
    // $validated keys are whitelisted: only declared fields present
    // safe to pass directly to repository->insert()
    ...
}
```

### Key behaviour: input whitelist

`validate()` returns `array_intersect_key($data, $this->rules)`. Only fields explicitly declared in the rule map are returned — all extra keys are silently dropped. This acts as an implicit whitelist and prevents mass-assignment issues.

---

## Validation rules per service (quick reference)

| Service | Field | Rules |
|---|---|---|
| `ContractService::create` | `unit_id` | Required, Numeric ≥ 1 |
| | `tenant_id` | Required, Numeric ≥ 1 |
| | `start_date` | Required |
| | `end_date` | Required, DateRange |
| | `rent_amount` | Required, Numeric ≥ 1 |
| | `deposit_amount` | Required, Numeric ≥ 0 |
| `ContractService::update` | `rent_amount` | Required, Numeric ≥ 1 |
| | `deposit_amount` | Required, Numeric ≥ 0 |
| | `end_date` | Required, DateRange |
| `InvoiceService::create` | `contract_id` | Required, Numeric ≥ 1 |
| | `period_start` | Required |
| | `period_end` | Required |
| | `total_amount` | Required, Numeric ≥ 1 |
| | `due_date` | Required |
| `PaymentService::create` | `invoice_id` | Required, Numeric ≥ 1 |
| | `amount` | Required, Numeric ≥ 1 |
| | `method` | Required, InArray[cash, bank_transfer] |
| `BookingService` | `unit_id` | Required, Numeric ≥ 1 |
| | `tenant_id` | Required, Numeric ≥ 1 |
| | `start_date` | Required |
| | `end_date` | Required |
| | `rent_amount` | Required, Numeric ≥ 1 |
| | `deposit_amount` | Required, Numeric ≥ 0 |
| | `payment_months` | Required, Numeric ≥ 1 |
| `TransferService` | `contract_id` | Required, Numeric ≥ 1 |
| | `from_unit_id` | Required, Numeric ≥ 1 |
| | `to_unit_id` | Required, Numeric ≥ 1 |
| | `new_rent` | Required, Numeric ≥ 1 |
| | `effective_date` | Required |
| `TenantService` | `name` | Required |
| | `email` | EmailRule (optional) |
| `RoomTypeService` | `name` | Required |
| | `property_id` | Required |
| | `base_price` | Required, Numeric ≥ 1 |
| | `price_type` | Required, InArray[monthly, daily] |
| `UnitService` | `code` | Required |
| | `room_type_id` | Required, Numeric ≥ 1 |
| `ReservationService` | `unit_id` | Required, Numeric ≥ 1 |
| | `tenant_id` | Required, Numeric ≥ 1 |
| | `start_date` | Required |
| | `end_date` | Required |
| | `deposit_amount` | Required, Numeric ≥ 0 |

---

## Cross-reference

- [[Services Overview]] — where validation is triggered
- [[UseCases Overview]] — transaction boundary wrapping validated calls
- [[AbstractRepository]] — persistence layer that receives clean validated data
