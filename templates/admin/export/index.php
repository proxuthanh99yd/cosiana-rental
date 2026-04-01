<?php
/**
 * Template: Export Page
 *
 * Expected variables:
 *   $properties   (array) - List of properties for filter
 *   $defaultFrom  (string) - Default from date (Y-m-d)
 *   $defaultTo    (string) - Default to date (Y-m-d)
 *
 * @package Cosiana\Rental
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

use Cosiana\Admin\Controllers\ExportController;
?>
<div class="wrap">
    <h1><?php esc_html_e('Export Reports', 'cosiana-rental'); ?></h1>

    <div class="cosiana-export-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 20px; margin-top: 20px;">

        <!-- Financial Report Card -->
        <div class="cosiana-panel">
            <div class="cosiana-panel-header">
                <h2>
                    <span class="dashicons dashicons-chart-bar" style="margin-right: 8px;"></span>
                    <?php esc_html_e('Financial Report', 'cosiana-rental'); ?>
                </h2>
            </div>
            <div class="cosiana-panel-body">
                <p style="color: #646970; margin-bottom: 16px;">
                    <?php esc_html_e('Export financial summary including revenue, outstanding invoices, contract activity, and deposit status.', 'cosiana-rental'); ?>
                </p>

                <form id="financial-report-form" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" target="_blank">
                    <input type="hidden" name="page" value="cosiana-rental-export">
                    <input type="hidden" name="action" value="financial-report">
                    <input type="hidden" name="format" value="excel">
                    <?php wp_nonce_field('cosiana_export_financial', '_wpnonce', false); ?>

                    <div class="cosiana-form-row" style="display: flex; gap: 12px; margin-bottom: 12px;">
                        <div class="cosiana-form-group" style="flex: 1;">
                            <label class="cosiana-form-label" for="financial-from"><?php esc_html_e('From Date', 'cosiana-rental'); ?></label>
                            <input type="date" id="financial-from" name="from" value="<?php echo esc_attr($defaultFrom); ?>" required style="width: 100%;">
                        </div>
                        <div class="cosiana-form-group" style="flex: 1;">
                            <label class="cosiana-form-label" for="financial-to"><?php esc_html_e('To Date', 'cosiana-rental'); ?></label>
                            <input type="date" id="financial-to" name="to" value="<?php echo esc_attr($defaultTo); ?>" required style="width: 100%;">
                        </div>
                    </div>

                    <div class="cosiana-form-group" style="margin-bottom: 16px;">
                        <label class="cosiana-form-label" for="financial-property"><?php esc_html_e('Property', 'cosiana-rental'); ?></label>
                        <select id="financial-property" name="property_id" style="width: 100%;">
                            <option value=""><?php esc_html_e('All Properties', 'cosiana-rental'); ?></option>
                            <?php foreach ($properties as $property): ?>
                                <option value="<?php echo esc_attr((string) $property['id']); ?>">
                                    <?php echo esc_html((string) $property['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div style="display: flex; gap: 8px;">
                        <button type="submit" class="button button-primary">
                            <span class="dashicons dashicons-download" style="margin-top: 3px;"></span>
                            <?php esc_html_e('Export Excel', 'cosiana-rental'); ?>
                        </button>
                        <button type="button" class="button cosiana-quick-date-btn" data-range="this-month">
                            <?php esc_html_e('This Month', 'cosiana-rental'); ?>
                        </button>
                        <button type="button" class="button cosiana-quick-date-btn" data-range="last-month">
                            <?php esc_html_e('Last Month', 'cosiana-rental'); ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- VNPay Reconciliation Card -->
        <div class="cosiana-panel">
            <div class="cosiana-panel-header">
                <h2>
                    <span class="dashicons dashicons-bank" style="margin-right: 8px;"></span>
                    <?php esc_html_e('VNPay Reconciliation', 'cosiana-rental'); ?>
                </h2>
            </div>
            <div class="cosiana-panel-body">
                <p style="color: #646970; margin-bottom: 16px;">
                    <?php esc_html_e('Export VNPay transaction list for bank reconciliation. Includes successful, failed, and pending transactions.', 'cosiana-rental'); ?>
                </p>

                <form id="vnpay-reconciliation-form" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" target="_blank">
                    <input type="hidden" name="page" value="cosiana-rental-export">
                    <input type="hidden" name="action" value="vnpay-reconciliation">
                    <input type="hidden" name="format" value="excel">
                    <?php wp_nonce_field('cosiana_export_vnpay', '_wpnonce', false); ?>

                    <div class="cosiana-form-row" style="display: flex; gap: 12px; margin-bottom: 16px;">
                        <div class="cosiana-form-group" style="flex: 1;">
                            <label class="cosiana-form-label" for="vnpay-from"><?php esc_html_e('From Date', 'cosiana-rental'); ?></label>
                            <input type="date" id="vnpay-from" name="from" value="<?php echo esc_attr($defaultFrom); ?>" required style="width: 100%;">
                        </div>
                        <div class="cosiana-form-group" style="flex: 1;">
                            <label class="cosiana-form-label" for="vnpay-to"><?php esc_html_e('To Date', 'cosiana-rental'); ?></label>
                            <input type="date" id="vnpay-to" name="to" value="<?php echo esc_attr($defaultTo); ?>" required style="width: 100%;">
                        </div>
                    </div>

                    <div style="display: flex; gap: 8px;">
                        <button type="submit" class="button button-primary">
                            <span class="dashicons dashicons-download" style="margin-top: 3px;"></span>
                            <?php esc_html_e('Export Excel', 'cosiana-rental'); ?>
                        </button>
                        <button type="button" class="button cosiana-quick-date-btn-vnpay" data-range="this-month">
                            <?php esc_html_e('This Month', 'cosiana-rental'); ?>
                        </button>
                        <button type="button" class="button cosiana-quick-date-btn-vnpay" data-range="last-month">
                            <?php esc_html_e('Last Month', 'cosiana-rental'); ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>

    <!-- Quick tips -->
    <div class="cosiana-panel" style="margin-top: 20px;">
        <div class="cosiana-panel-header">
            <h2>
                <span class="dashicons dashicons-info-outline" style="margin-right: 8px;"></span>
                <?php esc_html_e('Quick Tips', 'cosiana-rental'); ?>
            </h2>
        </div>
        <div class="cosiana-panel-body" style="padding: 16px;">
            <ul style="margin: 0; padding-left: 20px; color: #646970;">
                <li><?php esc_html_e('Financial Report includes revenue summary, outstanding invoices, contract activity, and deposit status.', 'cosiana-rental'); ?></li>
                <li><?php esc_html_e('VNPay Reconciliation helps you match transactions with bank statements.', 'cosiana-rental'); ?></li>
                <li><?php esc_html_e('Contract Settlement export is available from the contract detail page (for terminated/expired contracts).', 'cosiana-rental'); ?></li>
                <li><?php esc_html_e('All reports are exported as Excel (.xlsx) files with multiple sheets.', 'cosiana-rental'); ?></li>
            </ul>
        </div>
    </div>
</div>

<script>
(function() {
    'use strict';

    function setDateRange(fromInput, toInput, range) {
        const now = new Date();
        let from, to;

        if (range === 'this-month') {
            from = new Date(now.getFullYear(), now.getMonth(), 1);
            to = now;
        } else if (range === 'last-month') {
            from = new Date(now.getFullYear(), now.getMonth() - 1, 1);
            to = new Date(now.getFullYear(), now.getMonth(), 0);
        }

        if (from && to) {
            fromInput.value = from.toISOString().split('T')[0];
            toInput.value = to.toISOString().split('T')[0];
        }
    }

    // Financial report quick date buttons
    document.querySelectorAll('.cosiana-quick-date-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const range = this.dataset.range;
            const fromInput = document.getElementById('financial-from');
            const toInput = document.getElementById('financial-to');
            setDateRange(fromInput, toInput, range);
        });
    });

    // VNPay quick date buttons
    document.querySelectorAll('.cosiana-quick-date-btn-vnpay').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const range = this.dataset.range;
            const fromInput = document.getElementById('vnpay-from');
            const toInput = document.getElementById('vnpay-to');
            setDateRange(fromInput, toInput, range);
        });
    });
})();
</script>
