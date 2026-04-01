---
tags:
  - architecture
  - lifecycle
  - bootstrap
  - activation
  - cron
aliases:
  - Plugin Bootstrap
  - Activation Hook
  - Deactivation Hook
  - Boot Sequence
---

# Plugin Lifecycle

**Entry point file:** `cosiana-rental.php`

This document covers everything that happens from the moment WordPress loads the plugin file to when the full application is ready to serve requests.

---

## Constants Defined at Entry Point

Defined immediately when `cosiana-rental.php` is included by WordPress:

```php
define('COSIANA_RENTAL_DIR',     plugin_dir_path(__FILE__));
define('COSIANA_RENTAL_URL',     plugin_dir_url(__FILE__));
define('COSIANA_RENTAL_VERSION', '1.0.0');
define('COSIANA_RENTAL_SLUG',    'cosiana-rental');
define('COSIANA_RENTAL_PREFIX',  $wpdb->prefix . 'cosiana_');
```

These are the **only globals** the plugin defines. All other access goes through the [[Container]].

---

## Full Lifecycle Timeline

```mermaid
timeline
    title Plugin Lifecycle
    section Install / Activate
        register_activation_hook : Schema::run() — apply all pending migrations
                                 : CronScheduler::scheduleAll() — register WP-Cron events
    section Deactivate
        register_deactivation_hook : CronScheduler::unscheduleAll() — clear scheduled hooks
    section Every Page Load (plugins_loaded)
        plugins_loaded : 1. Composer autoload
                       : 2. Create Container instance
                       : 3. Register 4 ServiceProviders (register())
                       : 4. Boot 4 ServiceProviders (boot())
                       : 5. Build Router + register admin_menu hook
                       : 6. Register AJAX wp_ajax_cosiana_* hooks
                       : 7. Register admin_enqueue_scripts hook
                       : 8. CronScheduler::hookAll() — attach job callbacks
                       : 9. Schema::run() — apply any pending migrations (upgrades)
```

---

## Activation Hook

```php
register_activation_hook(__FILE__, function (): void {
    // 1. Run all pending database migrations
    $schema = new Cosiana\Database\Schema($GLOBALS['wpdb']);
    $schema->run();

    // 2. Schedule recurring cron events
    $scheduler = new Cosiana\Cron\CronScheduler();
    $scheduler->scheduleAll();

    // 3. Store the current DB version
    update_option('cosiana_rental_db_version', COSIANA_RENTAL_VERSION);

    // 4. Flush rewrite rules (if plugin adds any custom rewrite rules)
    flush_rewrite_rules();
});
```

> **Note:** The container and providers are **not** available inside the activation hook — it fires before `plugins_loaded`. Schema and CronScheduler are instantiated directly.

---

## Deactivation Hook

```php
register_deactivation_hook(__FILE__, function (): void {
    // Remove all scheduled cron events — jobs will not run while deactivated
    $scheduler = new Cosiana\Cron\CronScheduler();
    $scheduler->unscheduleAll();

    flush_rewrite_rules();
});
```

> **Does not** remove data or run `down()` migrations. Data is preserved across deactivation/reactivation cycles. Full uninstall is handled by `uninstall.php` (if present).

---

## Boot Sequence (plugins_loaded)

```mermaid
flowchart TD
    PL["plugins_loaded hook fires"]
    CA["require vendor/autoload.php\n(Composer PSR-4)"]
    CC["new Container()"]
    RP["Register providers:\n1. DatabaseServiceProvider\n2. AppServiceProvider\n3. ModuleServiceProvider\n4. EventServiceProvider\n→ provider->register() × 4"]
    BP["Boot providers:\n→ provider->boot() × 4"]
    BR["Router::registerMenus()\n(hooked to admin_menu)"]
    AJ["Register wp_ajax_cosiana_*\nhooks for all AJAX endpoints"]
    AS["Register admin_enqueue_scripts\nhook for assets"]
    CR["CronScheduler::hookAll()\nadd_action(cosiana_cron_*) × 3"]
    SM["Schema::run()\n— apply pending migrations\n(upgrade path)"]

    PL --> CA --> CC --> RP --> BP --> BR --> AJ --> AS --> CR --> SM

    style PL fill:#4a6fa5,color:#fff
    style SM fill:#5a8a6a,color:#fff
```

### Version-Gated Migration Check

```php
// During boot, after providers are ready:
$installedVersion = get_option('cosiana_rental_db_version', '0.0.0');

if (version_compare($installedVersion, COSIANA_RENTAL_VERSION, '<')) {
    $schema->run();  // applies only pending (unapplied) migrations
    update_option('cosiana_rental_db_version', COSIANA_RENTAL_VERSION);
}
```

This ensures schema upgrades run **once** when a new plugin version is deployed, without re-running already-applied migrations.

---

## Cron Schedules

Three recurring jobs are registered:

| Hook | Schedule | Job Class | Purpose |
|---|---|---|---|
| `cosiana_cron_expire_contracts` | Daily | `ExpireContractsJob` | Marks contracts past `end_date` as `expired` |
| `cosiana_cron_generate_invoices` | Daily | `GenerateInvoicesJob` | Generates monthly invoices for active contracts |
| `cosiana_cron_mark_overdue_invoices` | Daily | `MarkOverdueInvoicesJob` | Marks unpaid invoices past `due_date` as `overdue` |

`CronScheduler::scheduleAll()` uses `wp_schedule_event()` with `if (!wp_next_scheduled(...))` guards to prevent duplicate registrations.

`CronScheduler::hookAll()` runs on every page load to attach `add_action(hook, callback)` so the jobs execute when WP-Cron fires them.

---

## Hook Registration Summary

| WP Hook | Registered in | Purpose |
|---|---|---|
| `register_activation_hook` | `cosiana-rental.php` | Schema run + cron schedule |
| `register_deactivation_hook` | `cosiana-rental.php` | Cron unschedule |
| `plugins_loaded` | `cosiana-rental.php` | Full application bootstrap |
| `admin_menu` | `AppServiceProvider::boot()` | Register all admin pages |
| `admin_enqueue_scripts` | `AppServiceProvider::boot()` | Enqueue CSS/JS |
| `wp_ajax_cosiana_*` | `AppServiceProvider::boot()` | AJAX endpoints (logged-in) |
| `cosiana_cron_*` | `CronScheduler::hookAll()` | Cron job callbacks |
| `cosiana_rental_{event}` | `EventServiceProvider::boot()` | Domain event listeners |

---

## App Singleton

`App.php` holds the container as a static singleton for the rare cases where constructor injection is not feasible (e.g., inside WP filter callbacks registered from static context):

```php
class App
{
    private static ?Container $container = null;

    public static function getContainer(): Container
    {
        return self::$container
            ?? throw new \RuntimeException('App not booted');
    }

    public static function make(string $abstract): mixed
    {
        return self::getContainer()->make($abstract);
    }
}
```

> **Prefer constructor injection** in all production code. `App::make()` is a last resort for callbacks that cannot receive dependencies via constructor.

---

## Cross-Reference

- [[Container]] — created and populated during `plugins_loaded`
- [[ServiceProvider]] — all four providers registered here
- [[Migration System]] — `Schema::run()` called at activation and boot
- [[Router]] — admin menu registered in `AppServiceProvider::boot()`
- [[Architecture Overview]] — full system overview
