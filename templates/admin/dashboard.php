<?php
/**
 * Template: Dashboard
 *
 * Expected variables:
 *   $pageTitle         (string)
 *   $unitStats         (array{total: int})
 *   $revenueStats      (array{current_month: int, previous_month: int})
 *   $paymentStats      (array{pending: int, rejected: int})
 *   $invoiceAlerts     (array{overdue: int, upcoming: array})
 *   $expiringContracts (array)
 *   $properties        (array)
 *   $currentPropertyId (string)
 *
 * @package Cosiana\Rental
 */

defined('ABSPATH') || exit;

$revenueDelta = 0;
if ($revenueStats['previous_month'] > 0) {
    $revenueDelta = round(
        (($revenueStats['current_month'] - $revenueStats['previous_month']) / $revenueStats['previous_month']) * 100
    );
}
?>
<div class="wrap cosiana-dashboard">

    <div class="cosiana-dash-header">
        <h1><?php echo esc_html($pageTitle); ?></h1>
        <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="cosiana-dash-filter">
            <input type="hidden" name="page" value="cosiana-rental">
            <select name="property_id" onchange="this.form.submit()">
                <option value=""><?php esc_html_e('All Properties', 'cosiana-rental'); ?></option>
                <?php foreach ($properties as $property) : ?>
                    <option value="<?php echo esc_attr((string) $property['id']); ?>"
                        <?php selected($currentPropertyId, (string) $property['id']); ?>>
                        <?php echo esc_html($property['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <?php include COSIANA_RENTAL_DIR . 'templates/components/notices.php'; ?>

    <!-- KPI Cards -->
    <div class="cosiana-kpi-row">

        <!-- Units Card -->
        <div class="cosiana-kpi-card cosiana-kpi--blue">
            <div class="cosiana-kpi-icon">
                <span class="dashicons dashicons-building"></span>
            </div>
            <div class="cosiana-kpi-content">
                <span class="cosiana-kpi-value"><?php echo esc_html((string) $unitStats['total']); ?></span>
                <span class="cosiana-kpi-title"><?php esc_html_e('Total Units', 'cosiana-rental'); ?></span>
            </div>
        </div>

        <!-- Revenue Card -->
        <div class="cosiana-kpi-card cosiana-kpi--green">
            <div class="cosiana-kpi-icon">
                <span class="dashicons dashicons-chart-area"></span>
            </div>
            <div class="cosiana-kpi-content">
                <span class="cosiana-kpi-value"><?php echo esc_html(number_format($revenueStats['current_month'], 0, ',', '.')); ?><small>₫</small></span>
                <span class="cosiana-kpi-title"><?php esc_html_e('This Month', 'cosiana-rental'); ?></span>
            </div>
            <div class="cosiana-kpi-footer">
                <?php if ($revenueDelta !== 0) : ?>
                    <span class="cosiana-kpi-delta <?php echo $revenueDelta > 0 ? 'cosiana-delta--up' : 'cosiana-delta--down'; ?>">
                        <span class="dashicons dashicons-arrow-<?php echo $revenueDelta > 0 ? 'up' : 'down'; ?>-alt"></span>
                        <?php echo esc_html((string) abs($revenueDelta)); ?>%
                    </span>
                <?php endif; ?>
                <span class="cosiana-kpi-meta">
                    <?php esc_html_e('vs. previous month', 'cosiana-rental'); ?>
                </span>
            </div>
        </div>

        <!-- Payments Card -->
        <div class="cosiana-kpi-card cosiana-kpi--orange">
            <div class="cosiana-kpi-icon">
                <span class="dashicons dashicons-money-alt"></span>
            </div>
            <div class="cosiana-kpi-content">
                <span class="cosiana-kpi-value"><?php echo esc_html((string) $paymentStats['pending']); ?></span>
                <span class="cosiana-kpi-title"><?php esc_html_e('Pending Payments', 'cosiana-rental'); ?></span>
            </div>
            <div class="cosiana-kpi-footer">
                <?php if ($paymentStats['rejected'] > 0) : ?>
                    <span class="cosiana-kpi-alert">
                        <?php
                        echo esc_html(sprintf(
                            /* translators: %d: number of rejected payments */
                            __('%d rejected', 'cosiana-rental'),
                            $paymentStats['rejected']
                        ));
                        ?>
                    </span>
                <?php else : ?>
                    <span class="cosiana-kpi-meta"><?php esc_html_e('No rejected payments', 'cosiana-rental'); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Overdue Invoices Card -->
        <div class="cosiana-kpi-card <?php echo $invoiceAlerts['overdue'] > 0 ? 'cosiana-kpi--red' : 'cosiana-kpi--green'; ?>">
            <div class="cosiana-kpi-icon">
                <span class="dashicons dashicons-warning"></span>
            </div>
            <div class="cosiana-kpi-content">
                <span class="cosiana-kpi-value"><?php echo esc_html((string) $invoiceAlerts['overdue']); ?></span>
                <span class="cosiana-kpi-title"><?php esc_html_e('Overdue Invoices', 'cosiana-rental'); ?></span>
            </div>
            <div class="cosiana-kpi-footer">
                <?php if (count($invoiceAlerts['upcoming']) > 0) : ?>
                    <span class="cosiana-kpi-alert">
                        <?php
                        echo esc_html(sprintf(
                            /* translators: %d: number of invoices due soon */
                            __('%d due within 7 days', 'cosiana-rental'),
                            count($invoiceAlerts['upcoming'])
                        ));
                        ?>
                    </span>
                <?php else : ?>
                    <span class="cosiana-kpi-meta"><?php esc_html_e('No upcoming due', 'cosiana-rental'); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Contracts Card -->
        <div class="cosiana-kpi-card cosiana-kpi--red">
            <div class="cosiana-kpi-icon">
                <span class="dashicons dashicons-media-text"></span>
            </div>
            <div class="cosiana-kpi-content">
                <span class="cosiana-kpi-value"><?php echo esc_html((string) count($expiringContracts)); ?></span>
                <span class="cosiana-kpi-title"><?php esc_html_e('Expiring Soon', 'cosiana-rental'); ?></span>
            </div>
            <div class="cosiana-kpi-footer">
                <span class="cosiana-kpi-meta"><?php esc_html_e('Within 30 days', 'cosiana-rental'); ?></span>
            </div>
        </div>

    </div>

    <!-- Calendar Widget (full width) -->
    <?php if (!empty($properties)) : ?>
    <div class="cosiana-panel cosiana-dash-calendar-panel" style="margin-bottom: 20px;">
        <div class="cosiana-panel-header cosiana-dash-cal-header">
            <div class="cosiana-dash-cal-header__left">
                <h2>
                    <span class="dashicons dashicons-calendar-alt"></span>
                    <?php esc_html_e('Occupancy Calendar', 'cosiana-rental'); ?>
                </h2>
            </div>
            <div class="cosiana-dash-cal-header__right">
                <!-- Property selector -->
                <div class="cosiana-dash-cal-property">
                    <span class="dashicons dashicons-building"></span>
                    <select id="cosiana-dash-cal-property">
                        <?php $firstProp = true; ?>
                        <?php foreach ($properties as $property) : ?>
                            <option value="<?php echo esc_attr((string) $property['id']); ?>"
                                <?php if ($currentPropertyId !== '') : ?>
                                    <?php selected($currentPropertyId, (string) $property['id']); ?>
                                <?php elseif ($firstProp) : ?>
                                    selected
                                <?php endif; ?>>
                                <?php echo esc_html($property['name']); ?>
                            </option>
                            <?php $firstProp = false; ?>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- View modes -->
                <div class="cosiana-dash-view-modes">
                    <button type="button" class="cosiana-dash-view-btn cosiana-dash-view-btn--active" data-mode="1">1 <?php esc_html_e('month', 'cosiana-rental'); ?></button>
                    <button type="button" class="cosiana-dash-view-btn" data-mode="2">2 <?php esc_html_e('months', 'cosiana-rental'); ?></button>
                    <button type="button" class="cosiana-dash-view-btn" data-mode="3">3 <?php esc_html_e('months', 'cosiana-rental'); ?></button>
                    <span class="cosiana-dash-view-custom-wrap">
                        <button type="button" class="cosiana-dash-view-btn" data-mode="custom"><?php esc_html_e('Custom', 'cosiana-rental'); ?></button>
                        <div class="cosiana-custom-popover" id="cosiana-dash-custom-range">
                            <div class="cosiana-custom-popover__arrow"></div>
                            <div class="cosiana-custom-popover__body">
                                <div class="cosiana-custom-popover__field">
                                    <label class="cosiana-custom-popover__label"><?php esc_html_e('From', 'cosiana-rental'); ?></label>
                                    <input type="date" id="cosiana-dash-range-start" class="cosiana-range-input">
                                </div>
                                <div class="cosiana-custom-popover__field">
                                    <label class="cosiana-custom-popover__label"><?php esc_html_e('To', 'cosiana-rental'); ?></label>
                                    <input type="date" id="cosiana-dash-range-end" class="cosiana-range-input">
                                </div>
                                <button type="button" class="cosiana-btn cosiana-btn--primary cosiana-custom-popover__apply" id="cosiana-dash-apply-range">
                                    <span class="dashicons dashicons-yes-alt"></span>
                                    <?php esc_html_e('Apply', 'cosiana-rental'); ?>
                                </button>
                            </div>
                        </div>
                    </span>
                </div>

                <!-- Navigation -->
                <div class="cosiana-dash-cal-nav">
                    <button type="button" class="cosiana-nav-btn" id="cosiana-dash-prev-month" title="<?php esc_attr_e('Previous', 'cosiana-rental'); ?>">
                        <span class="dashicons dashicons-arrow-left-alt2"></span>
                    </button>
                    <span id="cosiana-dash-current-month" class="cosiana-nav-label"></span>
                    <button type="button" class="cosiana-nav-btn" id="cosiana-dash-next-month" title="<?php esc_attr_e('Next', 'cosiana-rental'); ?>">
                        <span class="dashicons dashicons-arrow-right-alt2"></span>
                    </button>
                    <button type="button" class="cosiana-nav-btn cosiana-nav-btn--today" id="cosiana-dash-today-btn" title="<?php esc_attr_e('Go to today', 'cosiana-rental'); ?>">
                        <?php esc_html_e('Today', 'cosiana-rental'); ?>
                    </button>
                </div>

                <!-- Link to full calendar -->
                <a href="<?php echo esc_url(admin_url('admin.php?page=cosiana-rental-booking')); ?>" class="cosiana-panel-link">
                    <?php esc_html_e('Open Booking Calendar', 'cosiana-rental'); ?>
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                </a>
            </div>
        </div>

        <!-- Stats Bar -->
        <div id="cosiana-dash-stats-bar" class="cosiana-cal-stats cosiana-dash-cal-stats" style="display: none;">
            <div class="cosiana-cal-stat">
                <span class="cosiana-cal-stat__value" id="cosiana-dash-stat-total">0</span>
                <span class="cosiana-cal-stat__label"><?php esc_html_e('Total', 'cosiana-rental'); ?></span>
            </div>
            <div class="cosiana-cal-stat cosiana-cal-stat--occupied">
                <span class="cosiana-cal-stat__value" id="cosiana-dash-stat-occupied">0</span>
                <span class="cosiana-cal-stat__label"><?php esc_html_e('Active', 'cosiana-rental'); ?></span>
            </div>
            <div class="cosiana-cal-stat cosiana-cal-stat--booking">
                <span class="cosiana-cal-stat__value" id="cosiana-dash-stat-booking">0</span>
                <span class="cosiana-cal-stat__label"><?php esc_html_e('Booking', 'cosiana-rental'); ?></span>
            </div>
            <div class="cosiana-cal-stat cosiana-cal-stat--available">
                <span class="cosiana-cal-stat__value" id="cosiana-dash-stat-available">0</span>
                <span class="cosiana-cal-stat__label"><?php esc_html_e('Available', 'cosiana-rental'); ?></span>
            </div>
            <div class="cosiana-cal-stat cosiana-cal-stat--rate">
                <span class="cosiana-cal-stat__value" id="cosiana-dash-stat-rate">0%</span>
                <span class="cosiana-cal-stat__label"><?php esc_html_e('Occupancy', 'cosiana-rental'); ?></span>
            </div>
            <div class="cosiana-cal-legend">
                <span class="cosiana-cal-legend__item"><i class="cosiana-dot cosiana-dot--active"></i> <?php esc_html_e('Active', 'cosiana-rental'); ?></span>
                <span class="cosiana-cal-legend__item"><i class="cosiana-dot cosiana-dot--booking"></i> <?php esc_html_e('Booking', 'cosiana-rental'); ?></span>
                <span class="cosiana-cal-legend__item"><i class="cosiana-dot cosiana-dot--expired"></i> <?php esc_html_e('Expired', 'cosiana-rental'); ?></span>
                <span class="cosiana-cal-legend__item"><i class="cosiana-dot cosiana-dot--empty"></i> <?php esc_html_e('Available', 'cosiana-rental'); ?></span>
            </div>
        </div>

        <!-- Calendar Grid -->
        <div class="cosiana-panel-body cosiana-panel-body--flush">
            <div id="cosiana-dash-calendar-container" class="cosiana-calendar-container"
                 data-property-id="<?php echo esc_attr($currentPropertyId !== '' ? $currentPropertyId : (string) ($properties[0]['id'] ?? '0')); ?>">
                <div class="cosiana-calendar-loading">
                    <div class="cosiana-loading-spinner"></div>
                    <span><?php esc_html_e('Loading calendar...', 'cosiana-rental'); ?></span>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Two-column body -->
    <div class="cosiana-dash-grid">

        <!-- Left: Expiring contracts -->
        <div class="cosiana-dash-main">

            <!-- Expiring Contracts -->
            <?php if (!empty($expiringContracts)) : ?>
            <div class="cosiana-panel">
                <div class="cosiana-panel-header">
                    <h2><?php esc_html_e('Contracts Expiring Within 30 Days', 'cosiana-rental'); ?></h2>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=cosiana-rental-contracts')); ?>" class="cosiana-panel-link">
                        <?php esc_html_e('View All', 'cosiana-rental'); ?>
                        <span class="dashicons dashicons-arrow-right-alt2"></span>
                    </a>
                </div>
                <div class="cosiana-panel-body cosiana-panel-body--flush">
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Contract No', 'cosiana-rental'); ?></th>
                                <th><?php esc_html_e('Tenant', 'cosiana-rental'); ?></th>
                                <th><?php esc_html_e('Unit', 'cosiana-rental'); ?></th>
                                <th><?php esc_html_e('End Date', 'cosiana-rental'); ?></th>
                                <th style="width: 100px; text-align: center;"><?php esc_html_e('Days Left', 'cosiana-rental'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($expiringContracts as $contract) :
                                $endDate = new \DateTime($contract['end_date']);
                                $today = new \DateTime(wp_date('Y-m-d'));
                                $daysLeft = max(0, (int) $today->diff($endDate)->format('%r%a'));
                                $urgency = $daysLeft <= 7 ? 'urgent' : ($daysLeft <= 14 ? 'warn' : 'ok');
                            ?>
                            <tr>
                                <td>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=cosiana-rental-contracts&action=edit&id=' . $contract['id'])); ?>"
                                       class="cosiana-contract-link">
                                        <?php echo esc_html($contract['contract_no']); ?>
                                    </a>
                                </td>
                                <td><?php echo esc_html($contract['tenant_name'] ?? '—'); ?></td>
                                <td><code><?php echo esc_html($contract['unit_code'] ?? '—'); ?></code></td>
                                <td><?php echo esc_html(wp_date(get_option('date_format'), strtotime($contract['end_date']))); ?></td>
                                <td style="text-align: center;">
                                    <span class="cosiana-days-badge cosiana-days--<?php echo esc_attr($urgency); ?>">
                                        <?php
                                        echo esc_html(sprintf(
                                            _n('%d day', '%d days', $daysLeft, 'cosiana-rental'),
                                            $daysLeft
                                        ));
                                        ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

        </div>

        <!-- Right: Alerts -->
        <div class="cosiana-dash-sidebar">

            <!-- Payment Alerts -->
            <?php if ($paymentStats['pending'] > 0 || $paymentStats['rejected'] > 0) : ?>
            <div class="cosiana-panel">
                <div class="cosiana-panel-header">
                    <h2><?php esc_html_e('Payment Alerts', 'cosiana-rental'); ?></h2>
                </div>
                <div class="cosiana-panel-body">
                    <?php if ($paymentStats['pending'] > 0) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=cosiana-rental-payments&status=pending')); ?>"
                       class="cosiana-alert-item cosiana-alert--warning">
                        <span class="dashicons dashicons-clock"></span>
                        <span>
                            <?php
                            echo esc_html(sprintf(
                                _n('%d pending payment', '%d pending payments', $paymentStats['pending'], 'cosiana-rental'),
                                $paymentStats['pending']
                            ));
                            ?>
                        </span>
                        <span class="dashicons dashicons-arrow-right-alt2"></span>
                    </a>
                    <?php endif; ?>
                    <?php if ($paymentStats['rejected'] > 0) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=cosiana-rental-payments&status=rejected')); ?>"
                       class="cosiana-alert-item cosiana-alert--danger">
                        <span class="dashicons dashicons-warning"></span>
                        <span>
                            <?php
                            echo esc_html(sprintf(
                                _n('%d rejected payment', '%d rejected payments', $paymentStats['rejected'], 'cosiana-rental'),
                                $paymentStats['rejected']
                            ));
                            ?>
                        </span>
                        <span class="dashicons dashicons-arrow-right-alt2"></span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Invoice Alerts -->
            <?php if ($invoiceAlerts['overdue'] > 0 || !empty($invoiceAlerts['upcoming'])) : ?>
            <div class="cosiana-panel">
                <div class="cosiana-panel-header">
                    <h2><?php esc_html_e('Invoice Alerts', 'cosiana-rental'); ?></h2>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=cosiana-rental-invoices')); ?>" class="cosiana-panel-link">
                        <?php esc_html_e('View All', 'cosiana-rental'); ?>
                        <span class="dashicons dashicons-arrow-right-alt2"></span>
                    </a>
                </div>
                <div class="cosiana-panel-body">
                    <?php if ($invoiceAlerts['overdue'] > 0) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=cosiana-rental-invoices&status=overdue')); ?>"
                       class="cosiana-alert-item cosiana-alert--danger">
                        <span class="dashicons dashicons-warning"></span>
                        <span>
                            <?php
                            echo esc_html(sprintf(
                                _n('%d overdue invoice', '%d overdue invoices', $invoiceAlerts['overdue'], 'cosiana-rental'),
                                $invoiceAlerts['overdue']
                            ));
                            ?>
                        </span>
                        <span class="dashicons dashicons-arrow-right-alt2"></span>
                    </a>
                    <?php endif; ?>
                    <?php foreach ($invoiceAlerts['upcoming'] as $upcomingInv) :
                        $dueDate = new \DateTime($upcomingInv['due_date']);
                        $today = new \DateTime(wp_date('Y-m-d'));
                        $daysUntilDue = max(0, (int) $today->diff($dueDate)->format('%r%a'));
                        $remaining = (int) $upcomingInv['total_amount'] - (int) $upcomingInv['paid_amount'];
                    ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=cosiana-rental-invoices&action=edit&id=' . $upcomingInv['id'])); ?>"
                       class="cosiana-alert-item cosiana-alert--warning">
                        <span class="dashicons dashicons-clock"></span>
                        <span>
                            <?php echo esc_html($upcomingInv['invoice_no']); ?> —
                            <?php echo esc_html(number_format($remaining, 0, ',', '.')); ?>₫ —
                            <?php
                            if ($daysUntilDue === 0) {
                                esc_html_e('Due today', 'cosiana-rental');
                            } else {
                                echo esc_html(sprintf(
                                    _n('Due in %d day', 'Due in %d days', $daysUntilDue, 'cosiana-rental'),
                                    $daysUntilDue
                                ));
                            }
                            ?>
                        </span>
                        <span class="dashicons dashicons-arrow-right-alt2"></span>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

        </div>

    </div>

</div>

<script>
(function() {
    'use strict';
    // Property selector for dashboard calendar
    var calPropertySelect = document.getElementById('cosiana-dash-cal-property');
    if (calPropertySelect) {
        calPropertySelect.addEventListener('change', function() {
            var container = document.getElementById('cosiana-dash-calendar-container');
            if (container) {
                container.dataset.propertyId = calPropertySelect.value;
                // Re-init the calendar module by dispatching a custom event
                container.dispatchEvent(new CustomEvent('cosiana:reload'));
            }
        });
    }
})();
</script>
