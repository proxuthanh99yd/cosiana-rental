---
tags: [reference, helpers, utility]
aliases: [helpers, DateHelper, MoneyHelper, StringHelper, TenantCrypto]
---

# Helpers Reference

All helpers are stateless utility classes in `includes/Core/Helpers/`.

---

## DateHelper

**File:** `includes/Core/Helpers/DateHelper.php`

| Method | Signature | Description |
|--------|-----------|-------------|
| `today()` | `(): string` | Current date `Y-m-d` in WordPress timezone |
| `now()` | `(): string` | Current datetime `Y-m-d H:i:s` in WP timezone |
| `periodToDateRange()` | `(string $start, PeriodType $type, int $count): DateRange` | Convert start + period to [[Value Objects\|DateRange]] |
| `diffInDays()` | `(string $from, string $to): int` | Integer day difference |
| `formatDate()` | `(string $date): string` | Format to WP date format |
| `isToday()` | `(string $date): bool` | Check if date is today |
| `isPast()` | `(string $date): bool` | Check if date is in the past |

---

## MoneyHelper

**File:** `includes/Core/Helpers/MoneyHelper.php`

| Method | Signature | Description |
|--------|-----------|-------------|
| `format()` | `(int $amount): string` | `1500000` → `"1,500,000"` |
| `formatWithCurrency()` | `(int $amount): string` | `1500000` → `"1,500,000 VND"` |
| `formatCompact()` | `(int $amount): string` | Vietnamese compact: `"1.5 triệu"`, `"1.5 tỷ"` |
| `fromInput()` | `(string\|int $value): int` | Strip dots, commas, spaces → integer |

> **Currency**: All amounts are VND (integer, no decimals). The `$amount` is always `int`.

---

## StringHelper

**File:** `includes/Core/Helpers/StringHelper.php`

| Method | Signature | Output Example |
|--------|-----------|----------------|
| `generateContractNo()` | `(int $year, int $seq): string` | `CSN-2026-0001` |
| `generateInvoiceNo()` | `(int $year, int $month, int $seq): string` | `INV-202601-0001` |
| `generateTransactionRef()` | `(): string` | `TXN-20260115143022-A3B4C5D6` |
| `sanitize()` | `(string $text): string` | Delegates to `sanitize_text_field()` |
| `truncate()` | `(string $text, int $len, string $suffix = '...'): string` | Truncated with suffix |

---

## TenantCrypto

**File:** `includes/Core/Helpers/TenantCrypto.php`

Encrypts/decrypts tenant `id_number` field using **AES-256-CBC**.

| Method | Description |
|--------|-------------|
| `encryptIdNumber(?string $plain)` | Encrypt → `base64(IV::ciphertext)` |
| `decryptIdNumber(?string $encrypted)` | Decrypt → plain text |
| `decryptRow(array $row)` | Decrypt `id_number` field in single row |
| `decryptRows(array $rows)` | Decrypt `id_number` in multiple rows |

### Encryption Details

| Parameter | Value |
|-----------|-------|
| Algorithm | `aes-256-cbc` |
| Key derivation | `hash('sha256', wp_salt('auth'))` → first 32 bytes |
| IV | Random per encryption (`openssl_random_pseudo_bytes(16)`) |
| Storage format | `base64(IV . '::' . ciphertext)` |

> **Important:** If `wp_salt('auth')` changes, all encrypted data becomes unrecoverable.

---

## Related

- [[Value Objects]] — Money, DateRange, ContractNo
- [[Security Model]] — Encryption details
- [[Services Overview]] — Services that use these helpers
