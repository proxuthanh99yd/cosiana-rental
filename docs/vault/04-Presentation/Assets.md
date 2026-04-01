---
tags:
  - presentation
  - assets
  - css
  - javascript
  - frontend
aliases:
  - Frontend Assets
  - CSS JS Assets
---

# Assets

All front-end assets are plain vanilla CSS and JavaScript — no build step, no bundler.
Files live in `assets/css/` and `assets/js/`. Enqueuing is handled in `AppServiceProvider::boot()` via `admin_enqueue_scripts`.

## Related

- [[Controllers]] — Slugs used to scope conditional asset loading
- [[AJAX Endpoints]] — Nonces and config injected via `wp_localize_script`

---

## Loading Strategy

Assets are loaded **conditionally per page** to avoid polluting unrelated admin screens.
The enqueue callback checks `get_current_screen()->id` (or the `page` query parameter) against each controller's slug before registering the asset.

```php
// Pseudo-code in AppServiceProvider::boot()
add_action('admin_enqueue_scripts', function (string $hookSuffix) use ($container) {
    if (! str_contains($hookSuffix, 'cosiana')) {
        return;
    }
    wp_enqueue_style('cosiana-shared', ...);
    wp_enqueue_script('cosiana-shared', ...);

    if (str_contains($hookSuffix, 'booking')) {
        wp_enqueue_style('cosiana-booking-calendar', ...);
        wp_enqueue_script('cosiana-booking-calendar', ...);
    }
    // … etc.
});
```

---

## CSS Files

All files are in `assets/css/`.

| File | Approx. lines | Loads on | Declared dependency |
|---|---|---|---|
| `shared.css` | 593 | All Cosiana admin pages | — |
| `dashboard.css` | 196 | Dashboard only (`cosiana-rental`) | `shared.css` |
| `booking-calendar.css` | 1744 | Booking calendar (`cosiana-rental-booking`) | `shared.css` |
| `contract.css` | 228 | Contracts **and** Invoices pages | `shared.css` |

### `shared.css`

Foundation layer. Defines:

- CSS custom properties (`--cosiana-*`) for brand colours, spacing, and typography
- Layout utilities: `.cosiana-card`, `.cosiana-grid`, `.cosiana-flex-*`
- Form styles: `.cosiana-form`, `.cosiana-field`, `.cosiana-error`
- Status badge colours consumed by the `status-badge.php` component
- Responsive table wrappers

### `dashboard.css`

Dashboard-only overrides for:

- KPI stat cards (occupancy %, revenue, expiring contracts)
- Revenue bar chart canvas container
- Expiring contracts alert widget

### `booking-calendar.css`

The largest stylesheet (1744 lines). Covers:

- Full monthly calendar grid with day/week headers
- Unit row layout with horizontal booking blocks
- Booking block colour coding by contract status (`booking`, `active`, `terminated`, `expired`)
- Inline booking modal and tenant search typeahead
- Hover/tooltip overlays for contract detail popover
- Mobile responsive collapse

### `contract.css`

Shared between Contracts and Invoices pages:

- Timeline status indicator (booking → active → terminated/expired)
- Payment badge and quick-pay button styles
- Invoice line-item table overrides

---

## JavaScript Files

All files are in `assets/js/`.

| File | Approx. lines | Loads on | Declared dependency |
|---|---|---|---|
| `shared.js` | 168 | All Cosiana admin pages | — |
| `booking-calendar.js` | 1052 | Booking calendar (`cosiana-rental-booking`) | `shared.js` |
| `contract.js` | 500 | Contracts **and** Invoices pages | `shared.js` |

### `shared.js`

Foundation layer. Exposes three globals:

```js
window.cosianaToast(message, type = 'success')
// Renders a dismissible toast notification (auto-dismiss 4 s)

window.cosianaConfirm(message)
// Returns Promise<boolean> — async confirm dialog replacing native window.confirm

window.escHtmlGlobal(str)
// Client-side HTML escaping; mirrors PHP esc_html() for dynamic DOM insertion
```

Also wires:

- Generic delete confirmation on `.cosiana-delete-link` anchors
- Form dirty-state guard (warns before navigating away from unsaved forms)
- Admin notice auto-dismiss (5 s for success notices)

### `booking-calendar.js`

Largest script (1052 lines). Responsibilities:

- Render and re-render the monthly calendar grid
- Month navigation (prev/next) via `cosiana_calendar_data` AJAX
- Property filter dropdown → re-fetch calendar data
- Unit row click → open contract detail popover via `cosiana_contract_detail` AJAX
- Empty cell click → open inline booking modal
- Booking modal:
  - Tenant search typeahead → `cosiana_search_tenants` AJAX (debounced 300 ms)
  - Unit info pre-fill → `cosiana_unit_info` AJAX
  - Inline tenant create form → `cosiana_create_tenant` AJAX
  - Form submit → standard PHP form POST (not AJAX) for full contract creation

### `contract.js`

Handles two features on both Contracts and Invoices admin pages:

**Quick Pay (Invoices page):**

1. Admin clicks "Quick Pay" → modal opens (pre-filled via `cosiana_invoice_info` AJAX)
2. Admin enters amount + method → POST to `cosiana_quick_pay`
3. On success: updates invoice row status badge and paid-amount cell in-place without full page reload

**Refund (Contracts page):**

1. Admin clicks "Refund" → modal opens
2. Admin enters amount → POST to `cosiana_refund`
3. On success: updates `refundable_amount` display in contract detail panel

---

## Localisation via `wp_localize_script`

The `cosiana-shared` script handle receives a single JS object with 50+ keys covering:

```php
wp_localize_script('cosiana-shared', 'cosianaL10n', [
    // Nonces
    'calendarNonce'     => wp_create_nonce('cosiana_calendar_nonce'),
    'quickPayNonce'     => wp_create_nonce('cosiana_quick_pay'),
    'invoiceFormNonce'  => wp_create_nonce('cosiana_invoice_form'),
    'refundNonce'       => wp_create_nonce('cosiana_refund'),

    // AJAX URL
    'ajaxUrl'           => admin_url('admin-ajax.php'),

    // UI strings (Vietnamese translations via __())
    'confirmDelete'     => __('Are you sure you want to delete this item?', 'cosiana-rental'),
    'confirmTerminate'  => __('Terminate this contract?', 'cosiana-rental'),
    'processing'        => __('Processing…', 'cosiana-rental'),
    'success'           => __('Saved successfully.', 'cosiana-rental'),
    // … 40+ more keys
]);
```

> Nonces are created fresh on every page load; they expire after 24 hours (WP default).
> All nonce values are scoped to their endpoint — no shared nonces between different AJAX actions.

---

## Version Busting

All assets are enqueued with the plugin version constant as the `$ver` argument:

```php
wp_enqueue_style('cosiana-shared', plugin_dir_url(__FILE__) . 'assets/css/shared.css', [], COSIANA_RENTAL_VERSION);
```

`COSIANA_RENTAL_VERSION` is defined in `cosiana-rental.php` and must be bumped on every release to bust browser caches.
