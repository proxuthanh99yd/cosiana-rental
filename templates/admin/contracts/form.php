<?php
/**
 * Template: Contract Form (Add / Edit)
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
 *
 * @package Cosiana\Rental
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$itemStatus = (string) ($item['status'] ?? 'active');
$isLocked = $isEdit && in_array($itemStatus, ['terminated', 'expired'], true);
?>
<div class="wrap">
    <h1><?php echo esc_html($pageTitle); ?></h1>

    <?php if ($isEdit): ?>
        <div style="margin: 8px 0 16px;">
            <?php
            $status = $itemStatus;
            include COSIANA_RENTAL_DIR . 'templates/components/status-badge.php';
            ?>
            <span style="margin-left: 8px; color: #787c82; font-size: 13px;">
                <?php echo esc_html((string) ($item['contract_no'] ?? '')); ?>
            </span>
        </div>
    <?php endif; ?>

    <?php include COSIANA_RENTAL_DIR . 'templates/components/notices.php'; ?>

    <?php if ($isLocked): ?>
        <div class="notice notice-warning inline">
            <p><?php esc_html_e('This contract has been terminated/expired and cannot be edited.', 'cosiana-rental'); ?></p>
        </div>
    <?php endif; ?>

    <div class="<?php echo $isLocked ? 'cosiana-form-locked' : ''; ?>">
        <form method="post" action="<?php echo esc_url($formAction); ?>">
            <?php wp_nonce_field($nonceAction); ?>

            <?php if ($isEdit): ?>
                <input type="hidden" name="id" value="<?php echo esc_attr((string) ($item['id'] ?? '')); ?>">
            <?php endif; ?>

            <table class="form-table" role="presentation">
                <?php if ($isEdit): ?>
                    <!-- Read-only fields on edit -->
                    <tr class="form-field">
                        <th scope="row">
                            <label><?php esc_html_e('Unit', 'cosiana-rental'); ?></label>
                        </th>
                        <td>
                            <p><strong><?php echo esc_html((string) ($item['unit_code'] ?? '')); ?></strong></p>
                        </td>
                    </tr>
                    <tr class="form-field">
                        <th scope="row">
                            <label><?php esc_html_e('Tenant', 'cosiana-rental'); ?></label>
                        </th>
                        <td>
                            <p><?php echo esc_html((string) ($item['tenant_name'] ?? '')); ?></p>
                        </td>
                    </tr>
                    <tr class="form-field">
                        <th scope="row">
                            <label><?php esc_html_e('Start Date', 'cosiana-rental'); ?></label>
                        </th>
                        <td>
                            <p><?php echo esc_html((string) ($item['start_date'] ?? '')); ?></p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php
                    $name = 'unit_id';
                    $label = __('Unit', 'cosiana-rental');
                    $type = 'select';
                    $value = $item['unit_id'] ?? '';
                    $required = true;
                    $options = $units;
                    include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

                    $name = 'tenant_id';
                    $label = __('Tenant', 'cosiana-rental');
                    $type = 'select';
                    $value = $item['tenant_id'] ?? '';
                    $required = true;
                    $options = $tenants;
                    include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

                    $name = 'start_date';
                    $label = __('Start Date', 'cosiana-rental');
                    $type = 'date';
                    $value = $item['start_date'] ?? '';
                    $required = true;
                    $options = [];
                    include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
                    ?>
                <?php endif; ?>

                <?php
                // Editable fields (both create and edit)
                $name = 'end_date';
                $label = __('End Date', 'cosiana-rental');
                $type = 'date';
                $value = $item['end_date'] ?? '';
                $required = true;
                $options = [];
                include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

                $name = 'rent_amount';
                $label = __('Rent Amount (VND)', 'cosiana-rental');
                $type = 'number';
                $value = $item['rent_amount'] ?? '';
                $required = true;
                $options = [];
                include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

                $name = 'deposit_amount';
                $label = __('Deposit Amount (VND)', 'cosiana-rental');
                $type = 'number';
                $value = $item['deposit_amount'] ?? '';
                $required = true;
                $options = [];
                include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
                ?>
            </table>

            <?php submit_button($isEdit ? sprintf(__('Update %s', 'cosiana-rental'), esc_html($label)) : sprintf(__('Add %s', 'cosiana-rental'), esc_html($label))); ?>
        </form>
    </div>

    <?php // ── Actions ── ?>
    <?php if ($isEdit): ?>
        <hr>
        <h2><?php esc_html_e('Actions', 'cosiana-rental'); ?></h2>
        <p>
            <?php if ($itemStatus === 'booking' && !empty($depositInvoice)): ?>
                <?php
                $depInvId = (int) ($depositInvoice['id'] ?? 0);
                $depInvNo = (string) ($depositInvoice['invoice_no'] ?? '');
                $depTotal = (int) ($depositInvoice['total_amount'] ?? 0);
                $depPaid  = (int) ($depositInvoice['paid_amount'] ?? 0);
                $depRemaining = $depTotal - $depPaid;
                ?>
                <a href="#" class="button button-primary cosiana-quick-pay-link"
                   data-invoice-id="<?php echo esc_attr((string) $depInvId); ?>"
                   data-invoice-no="<?php echo esc_attr($depInvNo); ?>">
                    <?php esc_html_e('Collect Deposit', 'cosiana-rental'); ?>
                </a>
                <span class="description" style="margin-left: 8px;">
                    <?php echo esc_html(sprintf(
                        /* translators: %1$s invoice no, %2$s remaining amount */
                        __('%1$s — Remaining: %2$s VND', 'cosiana-rental'),
                        $depInvNo,
                        number_format($depRemaining),
                    )); ?>
                </span>
            <?php endif; ?>
            <?php if ($itemStatus === 'booking'): ?>
                <?php
                $cancelUrl = wp_nonce_url(
                    admin_url('admin.php?page=' . ($slug ?? '') . '&action=terminate&id=' . (int) ($item['id'] ?? 0)),
                    'terminate_contract_' . (int) ($item['id'] ?? 0),
                );
                ?>
                <a href="<?php echo esc_url($cancelUrl); ?>" class="button cosiana-delete-link" style="color:#d63638;border-color:#d63638;">
                    <?php esc_html_e('Cancel Booking', 'cosiana-rental'); ?>
                </a>
            <?php endif; ?>
            <?php if ($itemStatus === 'active'): ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=' . ($slug ?? '') . '&action=change-unit&id=' . (int) ($item['id'] ?? 0))); ?>" class="button button-primary">
                    <?php esc_html_e('Change Unit', 'cosiana-rental'); ?>
                </a>
                <?php
                $terminateUrl = wp_nonce_url(
                    admin_url('admin.php?page=' . ($slug ?? '') . '&action=terminate&id=' . (int) ($item['id'] ?? 0)),
                    'terminate_contract_' . (int) ($item['id'] ?? 0),
                );
                ?>
                <a href="<?php echo esc_url($terminateUrl); ?>" class="button cosiana-delete-link" style="color:#d63638;border-color:#d63638;">
                    <?php esc_html_e('Terminate', 'cosiana-rental'); ?>
                </a>
            <?php endif; ?>
            <?php if (in_array($itemStatus, ['terminated', 'expired'], true)): ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=' . ($slug ?? '') . '&action=new&renew_from=' . (int) ($item['id'] ?? 0))); ?>" class="button button-primary">
                    <?php esc_html_e('Renew Contract', 'cosiana-rental'); ?>
                </a>
            <?php endif; ?>
            <?php
            $refundableAmount = (int) ($item['refundable_amount'] ?? 0);
            if ($refundableAmount > 0 && in_array($itemStatus, ['active', 'terminated', 'expired'], true)):
            ?>
                <a href="#" class="button cosiana-refund-link"
                   data-contract-id="<?php echo esc_attr((string) ($item['id'] ?? 0)); ?>"
                   data-contract-no="<?php echo esc_attr((string) ($item['contract_no'] ?? '')); ?>"
                   data-refundable="<?php echo esc_attr((string) $refundableAmount); ?>">
                    <?php echo esc_html(sprintf(
                        /* translators: %s refundable amount */
                        __('Refund (%s VND)', 'cosiana-rental'),
                        number_format($refundableAmount),
                    )); ?>
                </a>
            <?php endif; ?>
        </p>
    <?php endif; ?>

    <?php // ── Financial Summary ── ?>
    <?php if ($isEdit && isset($totalInvoiced)): ?>
        <hr>
        <div class="cosiana-panel">
            <div class="cosiana-panel-header">
                <h2><?php esc_html_e('Financial Summary', 'cosiana-rental'); ?></h2>
                <a href="<?php echo esc_url(admin_url('admin.php?page=cosiana-rental-invoices&search=' . urlencode((string) ($item['contract_no'] ?? '')))); ?>" class="cosiana-panel-link">
                    <?php esc_html_e('View All Invoices', 'cosiana-rental'); ?>
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                </a>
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
                                    /* translators: %1$d pending, %2$d paid, %3$d overdue invoice counts */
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
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Invoice No', 'cosiana-rental'); ?></th>
                                <th><?php esc_html_e('Type', 'cosiana-rental'); ?></th>
                                <th><?php esc_html_e('Period', 'cosiana-rental'); ?></th>
                                <th><?php esc_html_e('Amount', 'cosiana-rental'); ?></th>
                                <th><?php esc_html_e('Paid', 'cosiana-rental'); ?></th>
                                <th><?php esc_html_e('Deposit Applied', 'cosiana-rental'); ?></th>
                                <th><?php esc_html_e('Status', 'cosiana-rental'); ?></th>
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
                                    $typeLabels = [
                                        'deposit'    => __('Deposit', 'cosiana-rental'),
                                        'rent'       => __('Rent', 'cosiana-rental'),
                                        'adjustment' => __('Adjustment', 'cosiana-rental'),
                                    ];
                                    echo esc_html($typeLabels[$invoiceType] ?? ucfirst($invoiceType));
                                    ?>
                                </td>
                                <td><?php echo esc_html(($invoice['period_start'] ?? '') . ' — ' . ($invoice['period_end'] ?? '')); ?></td>
                                <td><?php echo esc_html(number_format((int) ($invoice['total_amount'] ?? 0)) . ' VND'); ?></td>
                                <td><?php echo esc_html(number_format((int) ($invoice['paid_amount'] ?? 0)) . ' VND'); ?></td>
                                <td>
                                    <?php
                                    $depositApplied = (int) ($invoice['deposit_applied_amount'] ?? 0);
                                    if ($depositApplied > 0) {
                                        echo esc_html(number_format($depositApplied) . ' VND');
                                    } else {
                                        echo '&mdash;';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php
                                    $status = (string) ($invoice['status'] ?? '');
                                    include COSIANA_RENTAL_DIR . 'templates/components/status-badge.php';
                                    ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php // ── Unit Change History (Timeline) ── ?>
    <?php if ($isEdit && !empty($transfers)): ?>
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
</div>
