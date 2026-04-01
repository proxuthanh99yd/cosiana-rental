---
tags:
  - runbooks
  - cron
  - scheduled-jobs
  - operations
aliases:
  - Cron Jobs
  - Scheduled Tasks
  - WP Cron
---

# Cron Jobs

The plugin schedules three WP-Cron jobs to handle time-based lifecycle transitions. All jobs are managed by `CronScheduler` and fire **hourly**.

## Related

- [[Schema Reference]] — `contracts`, `invoices`, `reservations` tables that jobs mutate
- [[Error Handling]] — Per-item exception handling pattern used in all jobs
- [[Booking to Active Contract]] — States that `ContractExpiryJob` operates on

---

## `CronScheduler`

**File:** `includes/Cron/CronScheduler.php`

Central registry for all cron hooks.

| Method | Called When | Purpose |
|---|---|---|
| `register(string $hook, callable $callback, string $interval)` | — | Register a hook/callback/interval triplet |
| `scheduleAll()` | Plugin **activation** hook | Schedule all registered events using `wp_schedule_event()` if not already scheduled |
| `hookAll()` | `AppServiceProvider::boot()` (every request) | Attach all callbacks to their WP hooks via `add_action()` |
| `unscheduleAll()` | Plugin **deactivation** hook | Clear all scheduled events via `wp_unschedule_event()` + `wp_clear_scheduled_hook()` |

```php
// Pseudo-code: how jobs are registered (ModuleServiceProvider or AppServiceProvider)
$scheduler->register('cosiana_rental_expire_contracts', [ContractExpiryJob::class, 'run'], 'hourly');
$scheduler->register('cosiana_rental_expire_holdings',  [ExpireHoldingJob::class,  'run'], 'hourly');
$scheduler->register('cosiana_rental_mark_overdue',     [MarkOverdueJob::class,    'run'], 'hourly');
```

---

## Job Reference

### `ContractExpiryJob`

**File:** `includes/Cron/ContractExpiryJob.php`
**Hook:** `cosiana_rental_expire_contracts`
**Interval:** `hourly`

**Purpose:** Expire all `active` contracts whose `end_date` is in the past.

**Algorithm:**

```php
$contracts = $contractRepo->findExpirable();
// SELECT * FROM wp_cosiana_contracts
// WHERE status = 'active' AND end_date < NOW() AND deleted_at IS NULL

foreach ($contracts as $contract) {
    try {
        $this->contractLifecycleManager->expire($contract['id']);
        // UPDATE contracts SET status = 'expired'
        // dispatchAfterCommit(ContractExpired)
    } catch (Throwable $e) {
        $this->logger->error('ContractExpiryJob failed for contract ' . $contract['id'], [
            'exception' => $e->getMessage(),
        ]);
        // Continue to next contract — one failure does not abort the batch
    }
}
```

**Side effects on success:**

- `contracts.status` → `'expired'`
- `ContractExpired` event dispatched (updates `availability` table)
- Audit log entry written

---

### `ExpireHoldingJob`

**File:** `includes/Cron/ExpireHoldingJob.php`
**Hook:** `cosiana_rental_expire_holdings`
**Interval:** `hourly`

**Purpose:** Cancel pending/holding reservations whose `holding_expires_at` deadline has passed.

**Algorithm:**

```php
$reservations = $reservationRepo->findExpiredHoldings();
// SELECT * FROM wp_cosiana_reservations
// WHERE status IN ('pending','holding')
// AND holding_expires_at < NOW()
// AND deleted_at IS NULL

foreach ($reservations as $reservation) {
    try {
        $this->reservationManager->expire($reservation['id']);
        // UPDATE reservations SET status = 'cancelled'
    } catch (Throwable $e) {
        $this->logger->error('ExpireHoldingJob failed for reservation ' . $reservation['id'], [
            'exception' => $e->getMessage(),
        ]);
    }
}
```

**Side effects on success:**

- `reservations.status` → `'cancelled'`
- `availability` table updated (unit dates freed)
- Audit log entry written

---

### `MarkOverdueJob`

**File:** `includes/Cron/MarkOverdueJob.php`
**Hook:** `cosiana_rental_mark_overdue`
**Interval:** `hourly`

**Purpose:** Mark unpaid or partially-paid invoices as `overdue` when their `due_date` has passed.

**Algorithm:**

```php
$invoices = $invoiceRepo->findMarkableOverdue();
// SELECT * FROM wp_cosiana_invoices
// WHERE status IN ('pending','partial')
// AND due_date < CURDATE()
// AND deleted_at IS NULL

foreach ($invoices as $invoice) {
    try {
        $this->invoiceService->markOverdue($invoice['id']);
        // UPDATE invoices SET status = 'overdue'
        // dispatchAfterCommit(InvoiceOverdue)
    } catch (Throwable $e) {
        $this->logger->error('MarkOverdueJob failed for invoice ' . $invoice['id'], [
            'exception' => $e->getMessage(),
        ]);
    }
}
```

**Side effects on success:**

- `invoices.status` → `'overdue'`
- `InvoiceOverdue` event dispatched (can trigger admin notification)
- Audit log entry written

---

## Error Handling Pattern

All three jobs follow the same pattern: **per-item try/catch** so that one bad row never blocks the rest of the batch.

```php
foreach ($items as $item) {
    try {
        $this->processItem($item);
    } catch (Throwable $e) {
        $this->logger->error(static::class . ' failed for item ' . $item['id'], [
            'message' => $e->getMessage(),
            'trace'   => $e->getTraceAsString(),
        ]);
        // intentionally continue — do not re-throw
    }
}
```

Errors are written to the WordPress error log via the plugin's `Logger` class wrapper around `error_log()`.

---

## Operational Notes

### Verifying Scheduled Events

```php
// In wp-admin → Tools → Cron Events (WP Crontrol plugin)
// or via WP-CLI:
wp cron event list | grep cosiana
```

### Manually Triggering a Job (WP-CLI)

```bash
wp cron event run cosiana_rental_expire_contracts
wp cron event run cosiana_rental_expire_holdings
wp cron event run cosiana_rental_mark_overdue
```

### Rescheduling After Config Change

If the plugin is deactivated and reactivated, `unscheduleAll()` then `scheduleAll()` re-registers all events cleanly.

### WP-Cron Reliability

WP-Cron fires on page load, which means jobs may run late on low-traffic sites. For production environments, disable WP-Cron in `wp-config.php` and use a real system cron:

```php
// wp-config.php
define('DISABLE_WP_CRON', true);
```

```bash
# /etc/cron.d/wordpress
*/5 * * * * www-data php /var/www/html/wp-cron.php >/dev/null 2>&1
```

---

## Job Summary Table

| Job | Hook | Interval | Query condition | Status transition |
|---|---|---|---|---|
| `ContractExpiryJob` | `cosiana_rental_expire_contracts` | hourly | `status='active' AND end_date < NOW()` | `active → expired` |
| `ExpireHoldingJob` | `cosiana_rental_expire_holdings` | hourly | `status IN ('pending','holding') AND holding_expires_at < NOW()` | `pending/holding → cancelled` |
| `MarkOverdueJob` | `cosiana_rental_mark_overdue` | hourly | `status IN ('pending','partial') AND due_date < CURDATE()` | `pending/partial → overdue` |
