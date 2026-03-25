<?php
/**
 * Template: Payment Form (Add / Edit)
 *
 * Expected variables:
 *   $pageTitle   (string)       - Page heading
 *   $item        (array|null)   - Existing payment data or null for new
 *   $isEdit      (bool)         - Whether this is an edit form
 *   $errors      (array)        - Associative array of field => error message
 *   $formAction  (string)       - Form action URL
 *   $nonceAction (string)       - Nonce action name
 *   $label       (string)       - Entity label (e.g. "Payment")
 *   $invoices    (array)        - Invoice options: id => "invoice_no"
 *
 * @package Cosiana\Rental
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$itemStatus = (string) ($item['status'] ?? 'pending');
$isLocked   = $isEdit && in_array($itemStatus, ['verified', 'rejected'], true);
?>
<div class="wrap">
    <h1><?php echo esc_html($pageTitle); ?></h1>

    <?php include COSIANA_RENTAL_DIR . 'templates/components/notices.php'; ?>

    <?php if ($isLocked): ?>
        <div class="notice notice-warning inline">
            <p>
                <?php esc_html_e(
                    'This payment has been finalised and cannot be edited.',
                    'cosiana-rental',
                ); ?>
            </p>
        </div>
    <?php else: ?>

    <form method="post" action="<?php echo esc_url($formAction); ?>">
        <?php wp_nonce_field($nonceAction); ?>

        <?php if ($isEdit): ?>
            <input type="hidden" name="id" value="<?php echo esc_attr((string) ($item['id'] ?? '')); ?>">
        <?php endif; ?>

        <table class="form-table" role="presentation">
            <?php if ($isEdit): ?>
                <!-- Read-only fields in edit mode -->
                <tr class="form-field">
                    <th scope="row">
                        <label><?php esc_html_e('Invoice No', 'cosiana-rental'); ?></label>
                    </th>
                    <td>
                        <strong><?php echo esc_html((string) ($item['invoice_no'] ?? '—')); ?></strong>
                    </td>
                </tr>
                <tr class="form-field">
                    <th scope="row">
                        <label><?php esc_html_e('Status', 'cosiana-rental'); ?></label>
                    </th>
                    <td>
                        <?php
                        $status = $itemStatus;
                        include COSIANA_RENTAL_DIR . 'templates/components/status-badge.php';
                        ?>
                    </td>
                </tr>
            <?php else: ?>
                <?php
                $name     = 'invoice_id';
                $label    = __('Invoice', 'cosiana-rental');
                $type     = 'select';
                $value    = $item['invoice_id'] ?? '';
                $required = true;
                $options  = $invoices;
                include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
                ?>
            <?php endif; ?>

            <?php
            $name     = 'amount';
            $label    = __('Amount (VND)', 'cosiana-rental');
            $type     = 'number';
            $value    = $item['amount'] ?? '';
            $required = true;
            $options  = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            $name     = 'method';
            $label    = __('Payment Method', 'cosiana-rental');
            $type     = 'select';
            $value    = $item['method'] ?? '';
            $required = true;
            $options  = [
                'cash'          => __('Cash', 'cosiana-rental'),
                'bank_transfer' => __('Bank Transfer', 'cosiana-rental'),
            ];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            $name     = 'transaction_ref';
            $label    = __('Transaction Reference', 'cosiana-rental');
            $type     = 'text';
            $value    = $item['transaction_ref'] ?? '';
            $required = false;
            $options  = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            $name     = 'idempotency_key';
            $label    = __('Idempotency Key', 'cosiana-rental');
            $type     = 'text';
            $value    = $item['idempotency_key'] ?? '';
            $required = false;
            $options  = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            $name     = 'paid_at';
            $label    = __('Paid At', 'cosiana-rental');
            $type     = 'date';
            $value    = $item['paid_at'] ?? '';
            $required = false;
            $options  = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
            ?>
        </table>

        <?php submit_button($isEdit ? sprintf(__('Update %s', 'cosiana-rental'), esc_html($label)) : sprintf(__('Add %s', 'cosiana-rental'), esc_html($label))); ?>
    </form>

    <?php endif; ?>
</div>
