<?php
/**
 * Template: Contract Form (Add / Edit) — Card Layout
 *
 * Expected variables:
 *   $pageTitle     (string)       - Page heading
 *   $item          (array|null)   - Existing contract data or null for new
 *   $isEdit        (bool)         - Whether this is an edit form
 *   $errors        (array)        - Associative array of field => error message
 *   $formAction    (string)       - Form action URL
 *   $nonceAction   (string)       - Nonce action name
 *   $label         (string)       - Entity label (e.g. "Contract")
 *   $units         (array)        - Unit options: id => "code"
 *   $tenants       (array)        - Tenant options: id => "name"
 *   $transfers     (array|null)   - Transfer history for this contract (edit only)
 *   $slug          (string|null)  - Page slug (edit only)
 *   $invoices      (array|null)   - Recent invoices for this contract (edit only)
 *   $totalInvoiced (int|null)     - Total invoiced amount (edit only)
 *   $totalPaid     (int|null)     - Total paid amount (edit only)
 *   $totalDepositApplied (int|null) - Total deposit applied across invoices (edit only)
 *   $balance       (int|null)     - Ledger balance (edit only)
 *   $invoiceCounts (array|null)   - Invoice counts by status (edit only)
 *   $depositInvoice (array|null) - Deposit invoice awaiting payment (booking status, edit only)
 *   $activityHistory (array|null) - Audit log entries for this contract (edit only)
 *
 * @package Cosiana\Rental
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$itemStatus = (string) ($item['status'] ?? 'active');
$isLocked = $isEdit && in_array($itemStatus, ['terminated', 'expired'], true);
?>
<div class="wrap">
    <?php if ($isEdit): ?>
        <div class="cosiana-contract-header">
            <h1><?php echo esc_html($pageTitle); ?></h1>
            <?php
            $status = $itemStatus;
            include COSIANA_RENTAL_DIR . 'templates/components/status-badge.php';
            ?>
            <span class="cosiana-contract-no"><?php echo esc_html((string) ($item['contract_no'] ?? '')); ?></span>
        </div>
    <?php else: ?>
        <h1><?php echo esc_html($pageTitle); ?></h1>
    <?php endif; ?>

    <?php include COSIANA_RENTAL_DIR . 'templates/components/notices.php'; ?>

    <?php if ($isLocked): ?>
        <div class="notice notice-warning inline" style="margin-bottom: 16px;">
            <p><?php esc_html_e('This contract has been terminated/expired and cannot be edited.', 'cosiana-rental'); ?></p>
        </div>
    <?php endif; ?>

    <?php if ($isEdit): ?>
    <!-- ═══ EDIT MODE: Two-column grid ═══ -->
    <div class="cosiana-contract-grid">

        <!-- ── Left Column: Contract Form ── -->
        <div class="cosiana-contract-main <?php echo $isLocked ? 'cosiana-form-locked' : ''; ?>">
            <div class="cosiana-panel">
                <div class="cosiana-panel-header">
                    <h2><?php esc_html_e('Contract Information', 'cosiana-rental'); ?></h2>
                </div>
                <div class="cosiana-panel-body">
                    <form method="post" action="<?php echo esc_url($formAction); ?>">
                        <?php wp_nonce_field($nonceAction); ?>
                        <input type="hidden" name="id" value="<?php echo esc_attr((string) ($item['id'] ?? '')); ?>">

                        <div class="cosiana-form-row">
                            <div class="cosiana-form-group">
                                <label class="cosiana-form-label"><?php esc_html_e('Unit', 'cosiana-rental'); ?></label>
                                <div class="cosiana-form-static"><strong><?php echo esc_html((string) ($item['unit_code'] ?? '')); ?></strong></div>
                            </div>
                            <div class="cosiana-form-group">
                                <label class="cosiana-form-label"><?php esc_html_e('Tenant', 'cosiana-rental'); ?></label>
                                <div class="cosiana-form-static"><?php echo esc_html((string) ($item['tenant_name'] ?? '')); ?></div>
                            </div>
                        </div>

                        <div class="cosiana-form-row">
                            <div class="cosiana-form-group">
                                <label class="cosiana-form-label"><?php esc_html_e('Start Date', 'cosiana-rental'); ?></label>
                                <div class="cosiana-form-static"><?php echo esc_html((string) ($item['start_date'] ?? '')); ?></div>
                            </div>
                            <div class="cosiana-form-group">
                                <label class="cosiana-form-label" for="end_date"><?php esc_html_e('End Date', 'cosiana-rental'); ?> <span class="required">*</span></label>
                                <input type="date" name="end_date" id="end_date" value="<?php echo esc_attr($item['end_date'] ?? ''); ?>" />
                                <?php if (!empty($errors['end_date'])): ?>
                                    <p class="cosiana-form-error"><?php echo esc_html($errors['end_date']); ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="cosiana-form-group">
                            <span class="cosiana-duration-badge" id="cosiana-contract-duration"
                                  data-start-date="<?php echo esc_attr((string) ($item['start_date'] ?? '')); ?>">---</span>
                        </div>

                        <div class="cosiana-form-row">
                            <div class="cosiana-form-group">
                                <label class="cosiana-form-label" for="rent_amount"><?php esc_html_e('Rent Amount (VND)', 'cosiana-rental'); ?> <span class="required">*</span></label>
                                <input type="number" name="rent_amount" id="rent_amount" value="<?php echo esc_attr($item['rent_amount'] ?? ''); ?>" min="1" />
                                <?php if (!empty($errors['rent_amount'])): ?>
                                    <p class="cosiana-form-error"><?php echo esc_html($errors['rent_amount']); ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="cosiana-form-group">
                                <label class="cosiana-form-label" for="deposit_amount"><?php esc_html_e('Deposit Amount (VND)', 'cosiana-rental'); ?> <span class="required">*</span></label>
                                <input type="number" name="deposit_amount" id="deposit_amount" value="<?php echo esc_attr($item['deposit_amount'] ?? ''); ?>" min="0" />
                                <?php if (!empty($errors['deposit_amount'])): ?>
                                    <p class="cosiana-form-error"><?php echo esc_html($errors['deposit_amount']); ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="cosiana-form-group">
                            <label class="cosiana-form-label" for="notes"><?php esc_html_e('Notes', 'cosiana-rental'); ?></label>
                            <textarea name="notes" id="notes" rows="3"><?php echo esc_textarea($item['notes'] ?? ''); ?></textarea>
                        </div>

                        <div class="cosiana-form-submit">
                            <?php submit_button(sprintf(__('Update %s', 'cosiana-rental'), esc_html($label)), 'primary', 'submit', false); ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- ── Right Column: Sidebar ── -->
        <div class="cosiana-contract-sidebar">

            <!-- Actions Panel -->
            <div class="cosiana-panel">
                <div class="cosiana-panel-header">
                    <h2><?php esc_html_e('Actions', 'cosiana-rental'); ?></h2>
                </div>
                <div class="cosiana-panel-body">
                    <div class="cosiana-actions-grid">
                        <?php if ($itemStatus === 'booking' && !empty($depositInvoice)): ?>
                            <?php
                            $depInvId = (int) ($depositInvoice['id'] ?? 0);
                            $depInvNo = (string) ($depositInvoice['invoice_no'] ?? '');
                            $depTotal = (int) ($depositInvoice['total_amount'] ?? 0);
                            $depPaid  = (int) ($depositInvoice['paid_amount'] ?? 0);
                            $depRemaining = $depTotal - $depPaid;
                            ?>
                            <a href="#" class="cosiana-action-btn cosiana-quick-pay-link"
                               data-invoice-id="<?php echo esc_attr((string) $depInvId); ?>"
                               data-invoice-no="<?php echo esc_attr($depInvNo); ?>">
                                <span class="dashicons dashicons-money-alt"></span>
                                <?php esc_html_e('Collect Deposit', 'cosiana-rental'); ?>
                            </a>
                            <span class="cosiana-actions-desc">
                                <?php echo esc_html(sprintf(
                                    '%s — %s: %s VND',
                                    $depInvNo,
                                    __('Remaining', 'cosiana-rental'),
                                    number_format($depRemaining),
                                )); ?>
                            </span>
                        <?php endif; ?>

                        <?php if ($itemStatus === 'booking'): ?>
                            <?php $contractId = (int) ($item['id'] ?? 0); ?>
                            <form method="post" action="<?php echo esc_url(admin_url('admin.php?page=' . ($slug ?? '') . '&action=terminate')); ?>" style="display:inline;" class="cosiana-terminate-form">
                                <input type="hidden" name="id" value="<?php echo esc_attr((string) $contractId); ?>">
                                <?php wp_nonce_field('terminate_contract_' . $contractId); ?>
                                <button type="submit" class="cosiana-action-btn cosiana-action-btn--danger">
                                    <span class="dashicons dashicons-dismiss"></span>
                                    <?php esc_html_e('Cancel Booking', 'cosiana-rental'); ?>
                                </button>
                            </form>
                        <?php endif; ?>

                        <?php if ($itemStatus === 'active'): ?>
                            <a href="#" class="cosiana-action-btn cosiana-change-unit-link"
                               data-contract-id="<?php echo esc_attr((string) ($item['id'] ?? 0)); ?>"
                               data-current-rent="<?php echo esc_attr((string) (int) ($item['rent_amount'] ?? 0)); ?>"
                               data-contract-end-date="<?php echo esc_attr((string) ($item['end_date'] ?? '')); ?>"
                               data-current-unit="<?php echo esc_attr((string) ($item['unit_code'] ?? '')); ?>">
                                <span class="dashicons dashicons-randomize"></span>
                                <?php esc_html_e('Change Unit', 'cosiana-rental'); ?>
                            </a>
                            <?php $contractId = (int) ($item['id'] ?? 0); ?>
                            <form method="post" action="<?php echo esc_url(admin_url('admin.php?page=' . ($slug ?? '') . '&action=terminate')); ?>" style="display:inline;" class="cosiana-terminate-form">
                                <input type="hidden" name="id" value="<?php echo esc_attr((string) $contractId); ?>">
                                <?php wp_nonce_field('terminate_contract_' . $contractId); ?>
                                <button type="submit" class="cosiana-action-btn cosiana-action-btn--danger">
                                    <span class="dashicons dashicons-no"></span>
                                    <?php esc_html_e('Terminate', 'cosiana-rental'); ?>
                                </button>
                            </form>
                        <?php endif; ?>

                        <?php if (in_array($itemStatus, ['terminated', 'expired'], true)): ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=' . ($slug ?? '') . '&action=new&renew_from=' . (int) ($item['id'] ?? 0))); ?>" class="cosiana-action-btn">
                                <span class="dashicons dashicons-update"></span>
                                <?php esc_html_e('Renew Contract', 'cosiana-rental'); ?>
                            </a>
                            <a href="<?php echo esc_url(\Cosiana\Admin\Controllers\ExportController::getSettlementExportUrl((int) ($item['id'] ?? 0), 'excel')); ?>" class="cosiana-action-btn" target="_blank">
                                <span class="dashicons dashicons-download"></span>
                                <?php esc_html_e('Settlement Export', 'cosiana-rental'); ?>
                            </a>
                        <?php endif; ?>

                        <?php
                        $refundableAmount = (int) ($item['refundable_amount'] ?? 0);
                        if ($refundableAmount > 0 && in_array($itemStatus, ['active', 'terminated', 'expired'], true)):
                        ?>
                            <a href="#" class="cosiana-action-btn cosiana-refund-link"
                               data-contract-id="<?php echo esc_attr((string) ($item['id'] ?? 0)); ?>"
                               data-contract-no="<?php echo esc_attr((string) ($item['contract_no'] ?? '')); ?>"
                               data-refundable="<?php echo esc_attr((string) $refundableAmount); ?>"
                               data-vnpay-payments="<?php echo esc_attr(wp_json_encode($vnpayPayments ?? [])); ?>">
                                <span class="dashicons dashicons-undo"></span>
                                <?php echo esc_html(sprintf(
                                    __('Refund (%s VND)', 'cosiana-rental'),
                                    number_format($refundableAmount),
                                )); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php // ── Refund History ── ?>
            <?php if (!empty($refunds)): ?>
            <div class="cosiana-panel">
                <div class="cosiana-panel-header">
                    <h2><?php esc_html_e('Refund History', 'cosiana-rental'); ?></h2>
                </div>
                <div class="cosiana-panel-body" style="padding: 0;">
                    <table class="cosiana-mini-table" style="width: 100%; border-collapse: collapse; font-size: 13px;">
                        <thead>
                            <tr style="background: #f0f0f1; border-bottom: 1px solid #dcdcde;">
                                <th style="padding: 8px 12px; text-align: left;">
                                    <?php esc_html_e('Date', 'cosiana-rental'); ?>
                                </th>
                                <th style="padding: 8px 12px; text-align: right;">
                                    <?php esc_html_e('Amount', 'cosiana-rental'); ?>
                                </th>
                                <th style="padding: 8px 12px; text-align: center;">
                                    <?php esc_html_e('Method', 'cosiana-rental'); ?>
                                </th>
                                <th style="padding: 8px 12px; text-align: center;">
                                    <?php esc_html_e('Status', 'cosiana-rental'); ?>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($refunds as $refund): ?>
                                <?php
                                $refundStatus = (string) ($refund['status'] ?? 'pending');
                                $statusColors = match ($refundStatus) {
                                    'completed' => ['bg' => '#edfaef', 'color' => '#00a32a'],
                                    'processing' => ['bg' => '#fff8e5', 'color' => '#996800'],
                                    'failed' => ['bg' => '#fcf0f1', 'color' => '#d63638'],
                                    default => ['bg' => '#f0f0f1', 'color' => '#50575e'],
                                };
                                $methodLabel = match ((string) ($refund['method'] ?? '')) {
                                    'cash' => __('Cash', 'cosiana-rental'),
                                    'bank_transfer' => __('Bank Transfer', 'cosiana-rental'),
                                    'vnpay' => 'VNPay',
                                    default => (string) ($refund['method'] ?? ''),
                                };
                                ?>
                                <tr style="border-bottom: 1px solid #f0f0f1;">
                                    <td style="padding: 8px 12px; white-space: nowrap;">
                                        <?php echo esc_html(
                                            wp_date('d/m/Y H:i', strtotime((string) ($refund['created_at'] ?? ''))),
                                        ); ?>
                                    </td>
                                    <td style="padding: 8px 12px; text-align: right; font-weight: 600; color: #d63638;">
                                        -<?php echo esc_html(number_format((int) ($refund['amount'] ?? 0))); ?>
                                    </td>
                                    <td style="padding: 8px 12px; text-align: center;">
                                        <?php echo esc_html($methodLabel); ?>
                                    </td>
                                    <td style="padding: 8px 12px; text-align: center;">
                                        <span style="display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 11px; font-weight: 600; background: <?php echo esc_attr($statusColors['bg']); ?>; color: <?php echo esc_attr($statusColors['color']); ?>;">
                                            <?php echo esc_html(ucfirst($refundStatus)); ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php if (!empty($refund['reason'])): ?>
                                <tr style="border-bottom: 1px solid #f0f0f1;">
                                    <td colspan="4" style="padding: 4px 12px 8px; color: #787c82; font-size: 12px; font-style: italic;">
                                        <?php echo esc_html((string) $refund['reason']); ?>
                                    </td>
                                </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

            <?php // ── Unit Change History (Timeline) ── ?>
            <?php if (!empty($transfers)): ?>
            <div class="cosiana-panel">
                <div class="cosiana-panel-header">
                    <h2><?php esc_html_e('Unit Change History', 'cosiana-rental'); ?></h2>
                </div>
                <div class="cosiana-panel-body">
                    <div class="cosiana-timeline">
                        <?php foreach ($transfers as $transfer): ?>
                            <?php
                            $priceDiff = (int) ($transfer['price_diff'] ?? 0);
                            $diffFormatted = $priceDiff > 0
                                ? '+' . number_format($priceDiff) . ' VND'
                                : number_format($priceDiff) . ' VND';
                            $diffColor = $priceDiff > 0 ? '#d63638' : ($priceDiff < 0 ? '#00a32a' : '#787c82');
                            ?>
                            <div class="cosiana-timeline-item">
                                <div class="cosiana-timeline-date">
                                    <?php echo esc_html((string) ($transfer['effective_date'] ?? '')); ?>
                                </div>
                                <div class="cosiana-timeline-body">
                                    <code><?php echo esc_html((string) ($transfer['from_unit_code'] ?? '')); ?></code>
                                    &rarr;
                                    <code><?php echo esc_html((string) ($transfer['to_unit_code'] ?? '')); ?></code>
                                    &nbsp;&middot;&nbsp;
                                    <?php echo esc_html(number_format((int) ($transfer['old_rent'] ?? 0))); ?>
                                    &rarr;
                                    <?php echo esc_html(number_format((int) ($transfer['new_rent'] ?? 0))); ?> VND
                                    &nbsp;
                                    <span style="color: <?php echo esc_attr($diffColor); ?>; font-weight: 600;">
                                        (<?php echo esc_html($diffFormatted); ?>)
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

        </div><!-- .cosiana-contract-sidebar -->
    </div><!-- .cosiana-contract-grid -->

    <?php // ── Financial Summary (full-width below grid) ── ?>
    <?php if (isset($totalInvoiced)): ?>
    <div class="cosiana-panel cosiana-contract-financial" style="margin-top: 16px;">
        <div class="cosiana-panel-header">
            <h2><?php esc_html_e('Financial Summary', 'cosiana-rental'); ?></h2>
            <div style="display: flex; gap: 8px; align-items: center;">
                <?php if ($itemStatus === 'active'): ?>
                    <a href="#" class="cosiana-action-btn cosiana-create-invoice-link"
                       data-contract-id="<?php echo esc_attr((string) ($item['id'] ?? 0)); ?>"
                       data-rent-amount="<?php echo esc_attr((string) ($item['rent_amount'] ?? 0)); ?>"
                       data-start-date="<?php echo esc_attr((string) ($item['start_date'] ?? '')); ?>"
                       data-end-date="<?php echo esc_attr((string) ($item['end_date'] ?? '')); ?>">
                        <span class="dashicons dashicons-plus-alt2"></span>
                        <?php esc_html_e('Add Invoice', 'cosiana-rental'); ?>
                    </a>
                <?php endif; ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=cosiana-rental-invoices&search=' . urlencode((string) ($item['contract_no'] ?? '')))); ?>" class="cosiana-panel-link">
                    <?php esc_html_e('View All', 'cosiana-rental'); ?>
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                </a>
            </div>
        </div>
        <div class="cosiana-panel-body">
            <div class="cosiana-financial-summary">
                <div class="cosiana-kpi-card cosiana-kpi--blue">
                    <div class="cosiana-kpi-content">
                        <span class="cosiana-kpi-value"><?php echo esc_html(number_format($totalInvoiced)); ?><small> VND</small></span>
                        <span class="cosiana-kpi-title"><?php esc_html_e('Total Invoiced', 'cosiana-rental'); ?></span>
                    </div>
                </div>
                <div class="cosiana-kpi-card cosiana-kpi--green">
                    <div class="cosiana-kpi-content">
                        <span class="cosiana-kpi-value"><?php echo esc_html(number_format($totalPaid)); ?><small> VND</small></span>
                        <span class="cosiana-kpi-title"><?php esc_html_e('Cash Received', 'cosiana-rental'); ?></span>
                    </div>
                </div>
                <div class="cosiana-kpi-card cosiana-kpi--purple">
                    <div class="cosiana-kpi-content">
                        <span class="cosiana-kpi-value"><?php echo esc_html(number_format($totalDepositApplied ?? 0)); ?><small> VND</small></span>
                        <span class="cosiana-kpi-title"><?php esc_html_e('Deposit Applied', 'cosiana-rental'); ?></span>
                    </div>
                </div>
                <div class="cosiana-kpi-card <?php echo $balance > 0 ? 'cosiana-kpi--red' : 'cosiana-kpi--orange'; ?>">
                    <div class="cosiana-kpi-content">
                        <span class="cosiana-kpi-value"><?php echo esc_html(number_format(abs($balance))); ?><small> VND</small></span>
                        <span class="cosiana-kpi-title">
                            <?php echo $balance > 0
                                ? esc_html__('Outstanding', 'cosiana-rental')
                                : esc_html__('Credit Balance', 'cosiana-rental'); ?>
                        </span>
                    </div>
                    <div class="cosiana-kpi-footer">
                        <span class="cosiana-kpi-meta">
                            <?php echo esc_html(sprintf(
                                __('%1$d pending, %2$d paid, %3$d overdue', 'cosiana-rental'),
                                $invoiceCounts['pending'] ?? 0,
                                $invoiceCounts['paid'] ?? 0,
                                $invoiceCounts['overdue'] ?? 0,
                            )); ?>
                        </span>
                    </div>
                </div>
            </div>

            <?php if (!empty($invoices)): ?>
                <table class="widefat striped cosiana-invoice-table" style="margin-top: 12px;">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Invoice No', 'cosiana-rental'); ?></th>
                            <th><?php esc_html_e('Type', 'cosiana-rental'); ?></th>
                            <th class="cosiana-text-right"><?php esc_html_e('Amount', 'cosiana-rental'); ?></th>
                            <th class="cosiana-text-right"><?php esc_html_e('Paid', 'cosiana-rental'); ?></th>
                            <th class="cosiana-text-right"><?php esc_html_e('Deposit Applied', 'cosiana-rental'); ?></th>
                            <th class="cosiana-text-right"><?php esc_html_e('Status', 'cosiana-rental'); ?></th>
                            <th class="cosiana-text-right"><?php esc_html_e('Actions', 'cosiana-rental'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($invoices as $invoice): ?>
                        <tr>
                            <td>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=cosiana-rental-invoices&action=edit&id=' . (int) $invoice['id'])); ?>">
                                    <?php echo esc_html((string) ($invoice['invoice_no'] ?? '')); ?>
                                </a>
                            </td>
                            <td>
                                <?php
                                $invoiceType = (string) ($invoice['type'] ?? 'rent');
                                $typeLabels = ['deposit' => __('Deposit', 'cosiana-rental'), 'rent' => __('Rent', 'cosiana-rental'), 'adjustment' => __('Adjustment', 'cosiana-rental')];
                                $typeClasses = ['deposit' => 'cosiana-type--deposit', 'rent' => 'cosiana-type--rent', 'adjustment' => 'cosiana-type--adjustment'];
                                ?>
                                <span class="cosiana-type-badge <?php echo esc_attr($typeClasses[$invoiceType] ?? ''); ?>">
                                    <?php echo esc_html($typeLabels[$invoiceType] ?? ucfirst($invoiceType)); ?>
                                </span>
                            </td>
                            <td class="cosiana-money cosiana-text-right"><?php echo esc_html(number_format((int) ($invoice['total_amount'] ?? 0))); ?></td>
                            <td class="cosiana-money cosiana-text-right"><?php echo esc_html(number_format((int) ($invoice['paid_amount'] ?? 0))); ?></td>
                            <td class="cosiana-money cosiana-text-right">
                                <?php
                                $depositApplied = (int) ($invoice['deposit_applied_amount'] ?? 0);
                                echo $depositApplied > 0 ? esc_html(number_format($depositApplied)) : '—';
                                ?>
                            </td>
                            <td class="cosiana-text-right">
                                <?php
                                $status = (string) ($invoice['status'] ?? '');
                                include COSIANA_RENTAL_DIR . 'templates/components/status-badge.php';
                                ?>
                            </td>
                            <td class="cosiana-invoice-actions cosiana-text-right">
                                <?php if (in_array((string) ($invoice['status'] ?? ''), ['pending', 'partial', 'overdue'], true)): ?>
                                    <a href="#" class="cosiana-quick-pay-link cosiana-invoice-pay-btn"
                                       data-invoice-id="<?php echo esc_attr((string) ($invoice['id'] ?? 0)); ?>"
                                       data-invoice-no="<?php echo esc_attr((string) ($invoice['invoice_no'] ?? '')); ?>">
                                        <span class="dashicons dashicons-money-alt"></span>
                                        <?php esc_html_e('Pay', 'cosiana-rental'); ?>
                                    </a>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php // ── Activity History (full-width below Financial Summary) ── ?>
    <?php
    $activityHistory = $activityHistory ?? [];
    $activityMax = 20;
    $activitySlice = array_slice($activityHistory, 0, $activityMax);
    if (!empty($activitySlice)):
    ?>
    <div class="cosiana-panel" style="margin-top: 16px;">
        <div class="cosiana-panel-header">
            <h2><?php esc_html_e('Activity History', 'cosiana-rental'); ?></h2>
            <?php if (count($activityHistory) > $activityMax): ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=cosiana-rental-audit-logs&entity=contract&entity_id=' . (int) ($item['id'] ?? 0))); ?>" class="cosiana-panel-link">
                    <?php esc_html_e('View All', 'cosiana-rental'); ?>
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                </a>
            <?php endif; ?>
        </div>
        <div class="cosiana-panel-body">
            <?php
            $systemActions = ['activated', 'expired', 'booking_created', 'overpayment_to_credit', 'synced', 'voided'];
            $destructiveActions = ['terminated', 'deleted', 'rejected'];

            // Human-readable field labels for diff display.
            $fieldLabels = [
                'rent_amount'    => __('Rent', 'cosiana-rental'),
                'deposit_amount' => __('Deposit', 'cosiana-rental'),
                'start_date'     => __('Start date', 'cosiana-rental'),
                'end_date'       => __('End date', 'cosiana-rental'),
                'status'         => __('Status', 'cosiana-rental'),
                'total_amount'   => __('Amount', 'cosiana-rental'),
                'due_date'       => __('Due date', 'cosiana-rental'),
                'period_start'   => __('Period start', 'cosiana-rental'),
                'period_end'     => __('Period end', 'cosiana-rental'),
                'amount'         => __('Amount', 'cosiana-rental'),
                'method'         => __('Method', 'cosiana-rental'),
                'paid_at'        => __('Paid at', 'cosiana-rental'),
            ];

            $moneyFields = ['rent_amount', 'deposit_amount', 'total_amount', 'amount', 'new_amount', 'deposit_applied_amount', 'paid_amount'];
            $methodLabels = ['cash' => __('Cash', 'cosiana-rental'), 'bank_transfer' => __('Bank Transfer', 'cosiana-rental')];
            ?>
            <ul class="cosiana-activity-notes">
                <?php foreach ($activitySlice as $log): ?>
                    <?php
                    $logEntity   = (string) ($log['entity'] ?? '');
                    $logAction   = (string) ($log['action'] ?? '');
                    $logUserId   = (int) ($log['user_id'] ?? 0);
                    $logTime     = (string) ($log['created_at'] ?? '');
                    $beforeData  = !empty($log['before_data']) ? json_decode((string) $log['before_data'], true) : null;
                    $afterData   = !empty($log['after_data'])  ? json_decode((string) $log['after_data'], true)  : null;

                    if (in_array($logAction, $destructiveActions, true)) {
                        $noteType = 'destructive';
                    } elseif (in_array($logAction, $systemActions, true)) {
                        $noteType = 'system';
                    } else {
                        $noteType = 'user';
                    }

                    if ($logUserId === 0) {
                        $logUserName = __('System', 'cosiana-rental');
                    } else {
                        $logUser     = get_userdata($logUserId);
                        $logUserName = $logUser ? $logUser->display_name : sprintf('#%d', $logUserId);
                    }

                    // ── Build main label with context ──
                    $logLabel = '';
                    $logDetails = [];

                    switch ($logEntity . ':' . $logAction) {
                        // ── Contract ──
                        case 'contract:booking_created':
                            $depAmt = (int) ($afterData['deposit_amount'] ?? 0);
                            $logLabel = __('Booking created — awaiting deposit.', 'cosiana-rental');
                            if ($depAmt > 0) {
                                $logDetails[] = sprintf(__('Deposit: %s VND', 'cosiana-rental'), number_format($depAmt));
                            }
                            break;

                        case 'contract:activated':
                            $logLabel = __('Contract activated — deposit fully paid.', 'cosiana-rental');
                            if (is_array($beforeData) && !empty($beforeData['status'])) {
                                $logDetails[] = sprintf('%s: %s → active', $fieldLabels['status'], $beforeData['status']);
                            }
                            break;

                        case 'contract:updated':
                            $logLabel = __('Contract details updated.', 'cosiana-rental');
                            if (is_array($beforeData) && is_array($afterData)) {
                                $diffFields = ['rent_amount', 'deposit_amount', 'start_date', 'end_date'];
                                foreach ($diffFields as $f) {
                                    if (isset($afterData[$f]) && isset($beforeData[$f]) && (string) $afterData[$f] !== (string) $beforeData[$f]) {
                                        $oldVal = in_array($f, $moneyFields, true) ? number_format((int) $beforeData[$f]) . ' VND' : (string) $beforeData[$f];
                                        $newVal = in_array($f, $moneyFields, true) ? number_format((int) $afterData[$f]) . ' VND' : (string) $afterData[$f];
                                        $logDetails[] = ($fieldLabels[$f] ?? $f) . ': ' . $oldVal . ' → ' . $newVal;
                                    }
                                }
                            }
                            break;

                        case 'contract:terminated':
                            $logLabel = __('Contract terminated.', 'cosiana-rental');
                            break;

                        case 'contract:expired':
                            $logLabel = __('Contract expired.', 'cosiana-rental');
                            break;

                        case 'contract:unit_changed':
                            $logLabel = __('Unit changed.', 'cosiana-rental');
                            break;

                        case 'contract:deleted':
                            $logLabel = __('Contract deleted.', 'cosiana-rental');
                            break;

                        case 'contract:overpayment_to_credit':
                            $logLabel = __('Overpayment credited to refundable balance.', 'cosiana-rental');
                            break;

                        // ── Invoice ──
                        case 'invoice:created':
                            $invNo   = (string) ($afterData['invoice_no'] ?? '');
                            $invType = (string) ($afterData['type'] ?? 'rent');
                            $invAmt  = (int) ($afterData['total_amount'] ?? 0);
                            $typeLabel = ['deposit' => __('Deposit', 'cosiana-rental'), 'rent' => __('Rent', 'cosiana-rental'), 'adjustment' => __('Adjustment', 'cosiana-rental')][$invType] ?? ucfirst($invType);
                            $logLabel = sprintf(__('Invoice %s created.', 'cosiana-rental'), $invNo);
                            $logDetails[] = sprintf('%s · %s VND', $typeLabel, number_format($invAmt));
                            if (!empty($afterData['period_start']) && !empty($afterData['period_end'])) {
                                $logDetails[] = sprintf('%s → %s', $afterData['period_start'], $afterData['period_end']);
                            }
                            break;

                        case 'invoice:updated':
                            $invNo = (string) ($beforeData['invoice_no'] ?? '');
                            $logLabel = sprintf(__('Invoice %s updated.', 'cosiana-rental'), $invNo);
                            if (is_array($beforeData) && is_array($afterData)) {
                                $invDiffFields = ['total_amount', 'due_date', 'period_start', 'period_end'];
                                foreach ($invDiffFields as $f) {
                                    if (isset($afterData[$f]) && isset($beforeData[$f]) && (string) $afterData[$f] !== (string) $beforeData[$f]) {
                                        $oldVal = in_array($f, $moneyFields, true) ? number_format((int) $beforeData[$f]) . ' VND' : (string) $beforeData[$f];
                                        $newVal = in_array($f, $moneyFields, true) ? number_format((int) $afterData[$f]) . ' VND' : (string) $afterData[$f];
                                        $logDetails[] = ($fieldLabels[$f] ?? $f) . ': ' . $oldVal . ' → ' . $newVal;
                                    }
                                }
                            }
                            break;

                        case 'invoice:synced':
                            $invNo  = (string) ($beforeData['invoice_no'] ?? '');
                            $reason = (string) ($afterData['reason'] ?? '');
                            $newAmt = (int) ($afterData['new_amount'] ?? 0);
                            $oldAmt = (int) ($beforeData['total_amount'] ?? 0);
                            $reasonLabel = $reason === 'contract_deposit_changed' ? __('deposit changed', 'cosiana-rental') : __('rent changed', 'cosiana-rental');
                            $logLabel = sprintf(__('Invoice %s synced — %s.', 'cosiana-rental'), $invNo, $reasonLabel);
                            if ($oldAmt !== $newAmt) {
                                $logDetails[] = sprintf('%s: %s → %s VND', $fieldLabels['total_amount'], number_format($oldAmt), number_format($newAmt));
                            }
                            break;

                        case 'invoice:voided':
                            $invNo = (string) ($beforeData['invoice_no'] ?? '');
                            $logLabel = sprintf(__('Invoice %s voided.', 'cosiana-rental'), $invNo);
                            if (!empty($afterData['reason'])) {
                                $logDetails[] = ucfirst(str_replace('_', ' ', (string) $afterData['reason']));
                            }
                            break;

                        case 'invoice:deleted':
                            $invNo = (string) ($beforeData['invoice_no'] ?? '');
                            $logLabel = sprintf(__('Invoice %s deleted.', 'cosiana-rental'), $invNo);
                            break;

                        // ── Payment ──
                        case 'payment:created':
                            $payAmt    = (int) ($afterData['amount'] ?? 0);
                            $payMethod = (string) ($afterData['method'] ?? '');
                            $payMethodLabel = $methodLabels[$payMethod] ?? ucfirst(str_replace('_', ' ', $payMethod));
                            $logLabel  = __('Payment recorded.', 'cosiana-rental');
                            $logDetails[] = sprintf('%s VND · %s', number_format($payAmt), $payMethodLabel);
                            if (!empty($afterData['transaction_ref'])) {
                                $logDetails[] = sprintf('Ref: %s', $afterData['transaction_ref']);
                            }
                            break;

                        case 'payment:verified':
                            $payAmt = (int) ($beforeData['amount'] ?? 0);
                            $logLabel = __('Payment verified.', 'cosiana-rental');
                            $logDetails[] = sprintf('%s VND', number_format($payAmt));
                            break;

                        case 'payment:rejected':
                            $payAmt = (int) ($beforeData['amount'] ?? 0);
                            $logLabel = __('Payment rejected.', 'cosiana-rental');
                            $logDetails[] = sprintf('%s VND', number_format($payAmt));
                            break;

                        case 'payment:updated':
                            $logLabel = __('Payment updated.', 'cosiana-rental');
                            if (is_array($beforeData) && is_array($afterData)) {
                                $payDiffFields = ['amount', 'method', 'paid_at'];
                                foreach ($payDiffFields as $f) {
                                    if (isset($afterData[$f]) && isset($beforeData[$f]) && (string) $afterData[$f] !== (string) $beforeData[$f]) {
                                        $oldVal = in_array($f, $moneyFields, true) ? number_format((int) $beforeData[$f]) . ' VND' : ($f === 'method' ? ($methodLabels[$beforeData[$f]] ?? $beforeData[$f]) : (string) $beforeData[$f]);
                                        $newVal = in_array($f, $moneyFields, true) ? number_format((int) $afterData[$f]) . ' VND' : ($f === 'method' ? ($methodLabels[$afterData[$f]] ?? $afterData[$f]) : (string) $afterData[$f]);
                                        $logDetails[] = ($fieldLabels[$f] ?? $f) . ': ' . $oldVal . ' → ' . $newVal;
                                    }
                                }
                            }
                            break;

                        case 'payment:deleted':
                            $payAmt = (int) ($beforeData['amount'] ?? 0);
                            $logLabel = __('Payment deleted.', 'cosiana-rental');
                            $logDetails[] = sprintf('%s VND', number_format($payAmt));
                            break;

                        default:
                            $logLabel = ucfirst(str_replace('_', ' ', $logAction)) . '.';
                            break;
                    }
                    ?>
                    <li class="cosiana-activity-note cosiana-activity-note--<?php echo esc_attr($noteType); ?>">
                        <div class="cosiana-note-content">
                            <?php echo esc_html($logLabel); ?>
                            <?php if (!empty($logDetails)): ?>
                                <ul class="cosiana-note-details">
                                    <?php foreach ($logDetails as $detail): ?>
                                        <li><?php echo esc_html($detail); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                        <p class="cosiana-note-meta">
                            <?php echo esc_html(wp_date('d/m/Y H:i', strtotime($logTime))); ?>
                            <?php echo esc_html(' — ' . $logUserName); ?>
                        </p>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php endif; ?>

    <?php else: ?>
    <!-- ═══ CREATE MODE: Single column ═══ -->
    <div class="cosiana-panel" style="max-width: 720px;">
        <div class="cosiana-panel-header">
            <h2><?php esc_html_e('Contract Information', 'cosiana-rental'); ?></h2>
        </div>
        <div class="cosiana-panel-body">
            <form method="post" action="<?php echo esc_url($formAction); ?>">
                <?php wp_nonce_field($nonceAction); ?>

                <div class="cosiana-form-row">
                    <div class="cosiana-form-group">
                        <label class="cosiana-form-label" for="unit_id"><?php esc_html_e('Unit', 'cosiana-rental'); ?> <span class="required">*</span></label>
                        <select name="unit_id" id="unit_id">
                            <option value=""><?php esc_html_e('— Select —', 'cosiana-rental'); ?></option>
                            <?php foreach ($units as $unitId => $unitCode): ?>
                                <option value="<?php echo esc_attr((string) $unitId); ?>" <?php selected($item['unit_id'] ?? '', (string) $unitId); ?>>
                                    <?php echo esc_html($unitCode); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!empty($errors['unit_id'])): ?>
                            <p class="cosiana-form-error"><?php echo esc_html($errors['unit_id']); ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="cosiana-form-group">
                        <label class="cosiana-form-label" for="tenant_id"><?php esc_html_e('Tenant', 'cosiana-rental'); ?> <span class="required">*</span></label>
                        <select name="tenant_id" id="tenant_id">
                            <option value=""><?php esc_html_e('— Select —', 'cosiana-rental'); ?></option>
                            <?php foreach ($tenants as $tenantId => $tenantName): ?>
                                <option value="<?php echo esc_attr((string) $tenantId); ?>" <?php selected($item['tenant_id'] ?? '', (string) $tenantId); ?>>
                                    <?php echo esc_html($tenantName); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!empty($errors['tenant_id'])): ?>
                            <p class="cosiana-form-error"><?php echo esc_html($errors['tenant_id']); ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="cosiana-form-row">
                    <div class="cosiana-form-group">
                        <label class="cosiana-form-label" for="start_date"><?php esc_html_e('Start Date', 'cosiana-rental'); ?> <span class="required">*</span></label>
                        <input type="date" name="start_date" id="start_date" value="<?php echo esc_attr($item['start_date'] ?? ''); ?>" />
                        <?php if (!empty($errors['start_date'])): ?>
                            <p class="cosiana-form-error"><?php echo esc_html($errors['start_date']); ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="cosiana-form-group">
                        <label class="cosiana-form-label" for="end_date"><?php esc_html_e('End Date', 'cosiana-rental'); ?> <span class="required">*</span></label>
                        <input type="date" name="end_date" id="end_date" value="<?php echo esc_attr($item['end_date'] ?? ''); ?>" />
                        <?php if (!empty($errors['end_date'])): ?>
                            <p class="cosiana-form-error"><?php echo esc_html($errors['end_date']); ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="cosiana-form-group">
                    <span class="cosiana-duration-badge" id="cosiana-contract-duration">---</span>
                </div>

                <div class="cosiana-form-row">
                    <div class="cosiana-form-group">
                        <label class="cosiana-form-label" for="rent_amount"><?php esc_html_e('Rent Amount (VND)', 'cosiana-rental'); ?> <span class="required">*</span></label>
                        <input type="number" name="rent_amount" id="rent_amount" value="<?php echo esc_attr($item['rent_amount'] ?? ''); ?>" min="1" />
                        <?php if (!empty($errors['rent_amount'])): ?>
                            <p class="cosiana-form-error"><?php echo esc_html($errors['rent_amount']); ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="cosiana-form-group">
                        <label class="cosiana-form-label" for="deposit_amount"><?php esc_html_e('Deposit Amount (VND)', 'cosiana-rental'); ?> <span class="required">*</span></label>
                        <input type="number" name="deposit_amount" id="deposit_amount" value="<?php echo esc_attr($item['deposit_amount'] ?? ''); ?>" min="0" />
                        <?php if (!empty($errors['deposit_amount'])): ?>
                            <p class="cosiana-form-error"><?php echo esc_html($errors['deposit_amount']); ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="cosiana-form-group">
                    <label class="cosiana-form-label" for="notes"><?php esc_html_e('Notes', 'cosiana-rental'); ?></label>
                    <textarea name="notes" id="notes" rows="3"><?php echo esc_textarea($item['notes'] ?? ''); ?></textarea>
                </div>

                <?php submit_button($isEdit ? sprintf(__('Update %s', 'cosiana-rental'), esc_html($label)) : sprintf(__('Add %s', 'cosiana-rental'), esc_html($label))); ?>
            </form>
        </div>
    </div>
    <?php endif; ?>
</div>
