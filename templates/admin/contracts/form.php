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
                        <?php endif; ?>

                        <?php
                        $refundableAmount = (int) ($item['refundable_amount'] ?? 0);
                        if ($refundableAmount > 0 && in_array($itemStatus, ['active', 'terminated', 'expired'], true)):
                        ?>
                            <a href="#" class="cosiana-action-btn cosiana-refund-link"
                               data-contract-id="<?php echo esc_attr((string) ($item['id'] ?? 0)); ?>"
                               data-contract-no="<?php echo esc_attr((string) ($item['contract_no'] ?? '')); ?>"
                               data-refundable="<?php echo esc_attr((string) $refundableAmount); ?>">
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

            <?php // ── Activity History ── ?>
            <?php
            $activityHistory = $activityHistory ?? [];
            $activityMax = 20;
            $activitySlice = array_slice($activityHistory, 0, $activityMax);
            if (!empty($activitySlice)):
            ?>
            <div class="cosiana-panel">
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
                    <div class="cosiana-timeline">
                        <?php
                        $actionLabels = [
                            'created'              => __('Created', 'cosiana-rental'),
                            'updated'              => __('Updated', 'cosiana-rental'),
                            'activated'            => __('Activated', 'cosiana-rental'),
                            'terminated'           => __('Terminated', 'cosiana-rental'),
                            'expired'              => __('Expired', 'cosiana-rental'),
                            'unit_changed'         => __('Unit Changed', 'cosiana-rental'),
                            'booking_created'      => __('Booking Created', 'cosiana-rental'),
                            'overpayment_to_credit' => __('Overpayment Credited', 'cosiana-rental'),
                            'deleted'              => __('Deleted', 'cosiana-rental'),
                        ];
                        ?>
                        <?php foreach ($activitySlice as $log): ?>
                            <?php
                            $logAction   = (string) ($log['action'] ?? '');
                            $logUserId   = (int) ($log['user_id'] ?? 0);
                            $logTime     = (string) ($log['created_at'] ?? '');
                            $logLabel    = $actionLabels[$logAction] ?? ucfirst(str_replace('_', ' ', $logAction));

                            if ($logUserId === 0) {
                                $logUserName = __('System', 'cosiana-rental');
                            } else {
                                $logUser     = get_userdata($logUserId);
                                $logUserName = $logUser ? $logUser->display_name : sprintf('#%d', $logUserId);
                            }
                            ?>
                            <div class="cosiana-timeline-item">
                                <div class="cosiana-timeline-date">
                                    <?php echo esc_html(wp_date('d/m/Y H:i', strtotime($logTime))); ?>
                                </div>
                                <div class="cosiana-timeline-body">
                                    <strong><?php echo esc_html($logLabel); ?></strong>
                                    <span style="color:#787c82; font-size:12px;">
                                        &mdash; <?php echo esc_html($logUserName); ?>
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
