<?php
/**
 * Template: Booking Calendar
 *
 * Expected variables:
 *   $pageTitle          (string)
 *   $properties         (array)
 *   $selectedPropertyId (int)
 *   $slug               (string)
 *
 * @package Cosiana\Rental
 */

defined('ABSPATH') || exit;
?>
<div class="wrap cosiana-booking-wrap">

    <?php include COSIANA_RENTAL_DIR . 'templates/components/notices.php'; ?>

    <!-- ── Toolbar Card ── -->
    <div class="cosiana-cal-toolbar">
        <div class="cosiana-cal-toolbar__left">
            <h1 class="cosiana-cal-toolbar__title">
                <span class="dashicons dashicons-calendar-alt"></span>
                <?php echo esc_html($pageTitle); ?>
            </h1>
        </div>

        <div class="cosiana-cal-toolbar__right">
            <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="cosiana-cal-toolbar__filter">
                <input type="hidden" name="page" value="<?php echo esc_attr($slug); ?>">
                <div class="cosiana-select-wrapper">
                    <span class="dashicons dashicons-building"></span>
                    <select name="property_id" id="cosiana-property-select" onchange="this.form.submit()">
                        <?php if (empty($properties)) : ?>
                            <option value=""><?php esc_html_e('No properties', 'cosiana-rental'); ?></option>
                        <?php else : ?>
                            <?php foreach ($properties as $property) : ?>
                                <option value="<?php echo esc_attr((string) $property['id']); ?>"
                                    <?php selected($selectedPropertyId, (int) $property['id']); ?>>
                                    <?php echo esc_html($property['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
            </form>

            <div class="cosiana-cal-view-modes">
                <button type="button" class="cosiana-view-btn cosiana-view-btn--active" data-mode="1">1 <?php esc_html_e('month', 'cosiana-rental'); ?></button>
                <button type="button" class="cosiana-view-btn" data-mode="2">2 <?php esc_html_e('months', 'cosiana-rental'); ?></button>
                <button type="button" class="cosiana-view-btn" data-mode="3">3 <?php esc_html_e('months', 'cosiana-rental'); ?></button>
                <span class="cosiana-view-custom-wrap">
                    <button type="button" class="cosiana-view-btn" data-mode="custom"><?php esc_html_e('Custom', 'cosiana-rental'); ?></button>
                    <div class="cosiana-custom-popover" id="cosiana-custom-range">
                        <div class="cosiana-custom-popover__arrow"></div>
                        <div class="cosiana-custom-popover__body">
                            <div class="cosiana-custom-popover__field">
                                <label class="cosiana-custom-popover__label"><?php esc_html_e('From', 'cosiana-rental'); ?></label>
                                <input type="date" id="cosiana-range-start" class="cosiana-range-input">
                            </div>
                            <div class="cosiana-custom-popover__field">
                                <label class="cosiana-custom-popover__label"><?php esc_html_e('To', 'cosiana-rental'); ?></label>
                                <input type="date" id="cosiana-range-end" class="cosiana-range-input">
                            </div>
                            <button type="button" class="cosiana-btn cosiana-btn--primary cosiana-custom-popover__apply" id="cosiana-apply-range">
                                <span class="dashicons dashicons-yes-alt"></span>
                                <?php esc_html_e('Apply', 'cosiana-rental'); ?>
                            </button>
                        </div>
                    </div>
                </span>
            </div>

            <div class="cosiana-cal-toolbar__nav">
                <button type="button" class="cosiana-nav-btn" id="cosiana-prev-month" title="<?php esc_attr_e('Previous', 'cosiana-rental'); ?>">
                    <span class="dashicons dashicons-arrow-left-alt2"></span>
                </button>
                <span id="cosiana-current-month" class="cosiana-nav-label"></span>
                <button type="button" class="cosiana-nav-btn" id="cosiana-next-month" title="<?php esc_attr_e('Next', 'cosiana-rental'); ?>">
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                </button>
                <button type="button" class="cosiana-nav-btn cosiana-nav-btn--today" id="cosiana-today-btn" title="<?php esc_attr_e('Go to today', 'cosiana-rental'); ?>">
                    <?php esc_html_e('Today', 'cosiana-rental'); ?>
                </button>
            </div>
        </div>
    </div>

    <!-- ── Stats Bar ── -->
    <div id="cosiana-stats-bar" class="cosiana-cal-stats" style="display: none;">
        <div class="cosiana-cal-stat">
            <span class="cosiana-cal-stat__value" id="cosiana-stat-total">0</span>
            <span class="cosiana-cal-stat__label"><?php esc_html_e('Total Units', 'cosiana-rental'); ?></span>
        </div>
        <div class="cosiana-cal-stat cosiana-cal-stat--occupied">
            <span class="cosiana-cal-stat__value" id="cosiana-stat-occupied">0</span>
            <span class="cosiana-cal-stat__label"><?php esc_html_e('Occupied', 'cosiana-rental'); ?></span>
        </div>
        <div class="cosiana-cal-stat cosiana-cal-stat--available">
            <span class="cosiana-cal-stat__value" id="cosiana-stat-available">0</span>
            <span class="cosiana-cal-stat__label"><?php esc_html_e('Available', 'cosiana-rental'); ?></span>
        </div>
        <div class="cosiana-cal-stat cosiana-cal-stat--rate">
            <span class="cosiana-cal-stat__value" id="cosiana-stat-rate">0%</span>
            <span class="cosiana-cal-stat__label"><?php esc_html_e('Occupancy', 'cosiana-rental'); ?></span>
        </div>
        <div class="cosiana-cal-legend">
            <span class="cosiana-cal-legend__item"><i class="cosiana-dot cosiana-dot--active"></i> <?php esc_html_e('Active', 'cosiana-rental'); ?></span>
            <span class="cosiana-cal-legend__item"><i class="cosiana-dot cosiana-dot--empty"></i> <?php esc_html_e('Available', 'cosiana-rental'); ?></span>
        </div>
    </div>

    <!-- ── Calendar Grid ── -->
    <div id="cosiana-calendar-container" class="cosiana-calendar-container"
         data-property-id="<?php echo esc_attr((string) $selectedPropertyId); ?>">
        <div class="cosiana-calendar-loading">
            <div class="cosiana-loading-spinner"></div>
            <span><?php esc_html_e('Loading calendar...', 'cosiana-rental'); ?></span>
        </div>
    </div>

    <!-- ── Booking Overlay (backdrop) ── -->
    <div id="cosiana-booking-overlay" class="cosiana-booking-overlay" style="display: none;"></div>

    <!-- ── Booking Form Panel ── -->
    <div id="cosiana-booking-panel" class="cosiana-booking-panel" style="display: none;">
        <div class="cosiana-panel-head">
            <div class="cosiana-panel-head__title">
                <span class="dashicons dashicons-plus-alt2"></span>
                <h2><?php esc_html_e('New Booking', 'cosiana-rental'); ?></h2>
            </div>
            <button type="button" class="cosiana-panel-head__close" id="cosiana-close-panel">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>

        <div class="cosiana-panel-content">
            <form method="post"
                  action="<?php echo esc_url(admin_url('admin.php?page=' . $slug . '&action=store')); ?>"
                  id="cosiana-booking-form">
                <?php wp_nonce_field('cosiana_booking'); ?>
                <input type="hidden" name="property_id" value="<?php echo esc_attr((string) $selectedPropertyId); ?>">
                <input type="hidden" name="unit_id" id="cosiana-bf-unit-id" value="">

                <!-- Unit Info Card -->
                <div class="cosiana-bf-card cosiana-bf-card--unit">
                    <div class="cosiana-bf-card__icon">
                        <span class="dashicons dashicons-admin-home"></span>
                    </div>
                    <div class="cosiana-bf-card__body">
                        <div class="cosiana-bf-card__title" id="cosiana-bf-unit-code"></div>
                        <div class="cosiana-bf-card__meta" id="cosiana-bf-unit-type"></div>
                    </div>
                </div>

                <!-- Tenant: Search or Create -->
                <div class="cosiana-bf-group">
                    <div class="cosiana-bf-group__header">
                        <label class="cosiana-bf-group__label">
                            <span class="dashicons dashicons-admin-users"></span>
                            <?php esc_html_e('Tenant', 'cosiana-rental'); ?>
                        </label>
                        <div class="cosiana-tenant-tabs">
                            <button type="button" class="cosiana-tenant-tab cosiana-tenant-tab--active" data-tab="search">
                                <span class="dashicons dashicons-search"></span>
                                <?php esc_html_e('Search', 'cosiana-rental'); ?>
                            </button>
                            <button type="button" class="cosiana-tenant-tab" data-tab="create">
                                <span class="dashicons dashicons-plus-alt2"></span>
                                <?php esc_html_e('Create New', 'cosiana-rental'); ?>
                            </button>
                        </div>
                    </div>

                    <input type="hidden" name="tenant_id" id="cosiana-bf-tenant-id" value="">

                    <!-- Tab: Search existing tenant -->
                    <div class="cosiana-tenant-pane cosiana-tenant-pane--active" id="cosiana-tenant-pane-search">
                        <div class="cosiana-tenant-autocomplete">
                            <input type="text" id="cosiana-bf-tenant-search"
                                   class="cosiana-bf-input"
                                   placeholder="<?php esc_attr_e('Search tenant by name or phone...', 'cosiana-rental'); ?>"
                                   autocomplete="off">
                            <div id="cosiana-tenant-results" class="cosiana-autocomplete-dropdown" style="display: none;"></div>
                        </div>
                    </div>

                    <!-- Tab: Create new tenant -->
                    <div class="cosiana-tenant-pane" id="cosiana-tenant-pane-create">
                        <div class="cosiana-bf-field">
                            <span class="cosiana-bf-field__label"><?php esc_html_e('Full Name', 'cosiana-rental'); ?> <abbr>*</abbr></span>
                            <input type="text" id="cosiana-bf-new-tenant-name" class="cosiana-bf-input"
                                   placeholder="<?php esc_attr_e('Enter full name', 'cosiana-rental'); ?>">
                        </div>
                        <div class="cosiana-bf-grid cosiana-bf-grid--2">
                            <div class="cosiana-bf-field">
                                <span class="cosiana-bf-field__label"><?php esc_html_e('Phone', 'cosiana-rental'); ?></span>
                                <input type="tel" id="cosiana-bf-new-tenant-phone" class="cosiana-bf-input"
                                       placeholder="<?php esc_attr_e('Phone number', 'cosiana-rental'); ?>">
                            </div>
                            <div class="cosiana-bf-field">
                                <span class="cosiana-bf-field__label"><?php esc_html_e('Email', 'cosiana-rental'); ?></span>
                                <input type="email" id="cosiana-bf-new-tenant-email" class="cosiana-bf-input"
                                       placeholder="<?php esc_attr_e('Email address', 'cosiana-rental'); ?>">
                            </div>
                        </div>
                        <button type="button" class="cosiana-btn cosiana-btn--secondary cosiana-btn--sm" id="cosiana-bf-create-tenant">
                            <span class="dashicons dashicons-plus-alt2"></span>
                            <?php esc_html_e('Create Tenant', 'cosiana-rental'); ?>
                        </button>
                    </div>

                    <!-- Selected tenant card (shown after search select or create) -->
                    <div id="cosiana-bf-tenant-selected" class="cosiana-bf-tenant-card" style="display: none;">
                        <div class="cosiana-bf-tenant-card__header">
                            <span class="dashicons dashicons-admin-users"></span>
                            <span id="cosiana-bf-tenant-name" class="cosiana-bf-tenant-card__name"></span>
                            <button type="button" class="cosiana-bf-tenant-card__remove" id="cosiana-bf-tenant-clear">
                                <span class="dashicons dashicons-dismiss"></span>
                            </button>
                        </div>
                        <div class="cosiana-bf-tenant-card__body">
                            <div class="cosiana-bf-tenant-card__row">
                                <span class="dashicons dashicons-phone"></span>
                                <span id="cosiana-bf-tenant-phone">&mdash;</span>
                            </div>
                            <div class="cosiana-bf-tenant-card__row">
                                <span class="dashicons dashicons-email"></span>
                                <span id="cosiana-bf-tenant-email">&mdash;</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Dates -->
                <div class="cosiana-bf-group">
                    <label class="cosiana-bf-group__label">
                        <span class="dashicons dashicons-calendar"></span>
                        <?php esc_html_e('Contract Period', 'cosiana-rental'); ?>
                    </label>
                    <div class="cosiana-bf-grid cosiana-bf-grid--2">
                        <div class="cosiana-bf-field">
                            <span class="cosiana-bf-field__label"><?php esc_html_e('From', 'cosiana-rental'); ?></span>
                            <input type="date" name="start_date" id="cosiana-bf-start-date" class="cosiana-bf-input" required>
                        </div>
                        <div class="cosiana-bf-field">
                            <span class="cosiana-bf-field__label"><?php esc_html_e('To', 'cosiana-rental'); ?></span>
                            <input type="date" name="end_date" id="cosiana-bf-end-date" class="cosiana-bf-input" required>
                        </div>
                    </div>
                </div>

                <!-- Conflict Warning -->
                <div id="cosiana-bf-conflict" class="cosiana-bf-conflict-warning" style="display: none;"></div>

                <!-- Financials -->
                <div class="cosiana-bf-group">
                    <label class="cosiana-bf-group__label">
                        <span class="dashicons dashicons-money-alt"></span>
                        <?php esc_html_e('Financials', 'cosiana-rental'); ?>
                    </label>

                    <div class="cosiana-bf-field">
                        <span class="cosiana-bf-field__label"><?php esc_html_e('Rent Amount', 'cosiana-rental'); ?></span>
                        <div class="cosiana-bf-input-group">
                            <input type="number" name="rent_amount" id="cosiana-bf-rent"
                                   class="cosiana-bf-input" min="0" step="1000" required>
                            <span class="cosiana-bf-input-group__suffix">VND/<?php esc_html_e('month', 'cosiana-rental'); ?></span>
                        </div>
                    </div>

                    <div class="cosiana-bf-grid cosiana-bf-grid--2">
                        <div class="cosiana-bf-field">
                            <span class="cosiana-bf-field__label"><?php esc_html_e('Deposit', 'cosiana-rental'); ?></span>
                            <div class="cosiana-bf-input-group">
                                <input type="number" name="deposit_amount" id="cosiana-bf-deposit"
                                       class="cosiana-bf-input" min="0" step="1000" value="0" required>
                                <span class="cosiana-bf-input-group__suffix">VND</span>
                            </div>
                        </div>
                        <div class="cosiana-bf-field">
                            <span class="cosiana-bf-field__label"><?php esc_html_e('Payment Cycle', 'cosiana-rental'); ?></span>
                            <select name="payment_months" id="cosiana-bf-payment-months" class="cosiana-bf-input">
                                <?php for ($i = 1; $i <= 10; $i++) : ?>
                                    <option value="<?php echo esc_attr((string) $i); ?>">
                                        <?php echo esc_html(sprintf(
                                            _n('%d month', '%d months', $i, 'cosiana-rental'),
                                            $i
                                        )); ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>

                    <div class="cosiana-bf-grid cosiana-bf-grid--2">
                        <div class="cosiana-bf-field">
                            <span class="cosiana-bf-field__label"><?php esc_html_e('Deposit Method', 'cosiana-rental'); ?></span>
                            <select name="deposit_method" id="cosiana-bf-deposit-method" class="cosiana-bf-input">
                                <option value=""><?php esc_html_e('— Select —', 'cosiana-rental'); ?></option>
                                <option value="cash"><?php esc_html_e('Cash', 'cosiana-rental'); ?></option>
                                <option value="bank_transfer"><?php esc_html_e('Bank Transfer', 'cosiana-rental'); ?></option>
                            </select>
                        </div>
                        <div class="cosiana-bf-field" id="cosiana-bf-txn-ref-wrap" style="display: none;">
                            <span class="cosiana-bf-field__label"><?php esc_html_e('Transaction Ref', 'cosiana-rental'); ?></span>
                            <input type="text" name="deposit_transaction_ref" id="cosiana-bf-txn-ref"
                                   class="cosiana-bf-input"
                                   placeholder="<?php esc_attr_e('Bank transaction reference', 'cosiana-rental'); ?>">
                        </div>
                    </div>

                    <label class="cosiana-bf-toggle">
                        <input type="checkbox" name="deposit_deducted" id="cosiana-bf-deposit-deducted" value="1">
                        <span class="cosiana-bf-toggle__slider"></span>
                        <span class="cosiana-bf-toggle__text">
                            <?php esc_html_e('Deduct deposit from first invoice', 'cosiana-rental'); ?>
                        </span>
                    </label>
                </div>

                <!-- Notes -->
                <div class="cosiana-bf-group">
                    <label class="cosiana-bf-group__label">
                        <span class="dashicons dashicons-edit"></span>
                        <?php esc_html_e('Internal Notes', 'cosiana-rental'); ?>
                    </label>
                    <textarea name="notes" id="cosiana-bf-notes" class="cosiana-bf-input" rows="3"
                              placeholder="<?php esc_attr_e('Optional notes about this booking...', 'cosiana-rental'); ?>"></textarea>
                </div>

                <!-- Invoice Preview -->
                <div class="cosiana-bf-group">
                    <label class="cosiana-bf-group__label">
                        <span class="dashicons dashicons-media-spreadsheet"></span>
                        <?php esc_html_e('Invoice Preview', 'cosiana-rental'); ?>
                    </label>
                    <div id="cosiana-invoice-preview" class="cosiana-invoice-preview">
                        <div class="cosiana-invoice-preview__empty">
                            <span class="dashicons dashicons-editor-table"></span>
                            <p><?php esc_html_e('Fill in the dates and rent amount to see invoices.', 'cosiana-rental'); ?></p>
                        </div>
                    </div>
                </div>

                <!-- Actions -->
                <div class="cosiana-bf-actions">
                    <button type="submit" class="cosiana-btn cosiana-btn--primary" id="cosiana-bf-submit">
                        <span class="dashicons dashicons-saved"></span>
                        <?php esc_html_e('Create Booking', 'cosiana-rental'); ?>
                    </button>
                    <button type="button" class="cosiana-btn cosiana-btn--ghost" id="cosiana-bf-cancel">
                        <?php esc_html_e('Cancel', 'cosiana-rental'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ── Contract Detail Overlay (backdrop) ── -->
    <div id="cosiana-detail-overlay" class="cosiana-booking-overlay" style="display: none;"></div>

    <!-- ── Contract Detail Panel (sidebar) ── -->
    <div id="cosiana-detail-panel" class="cosiana-booking-panel cosiana-detail-panel" style="display: none;">
        <div class="cosiana-panel-head">
            <div class="cosiana-panel-head__title">
                <span class="dashicons dashicons-clipboard"></span>
                <h2><?php esc_html_e('Contract Detail', 'cosiana-rental'); ?></h2>
            </div>
            <button type="button" class="cosiana-panel-head__close" id="cosiana-close-detail">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>

        <div class="cosiana-panel-content" id="cosiana-detail-content">
            <div class="cosiana-calendar-loading">
                <div class="cosiana-loading-spinner"></div>
                <span><?php esc_html_e('Loading...', 'cosiana-rental'); ?></span>
            </div>
        </div>
    </div>

</div>
