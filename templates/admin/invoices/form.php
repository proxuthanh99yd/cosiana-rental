<?php
/**
 * Template: Invoice Form (Add / Edit)
 *
 * Expected variables:
 *   $pageTitle   (string)       - Page heading
 *   $item        (array|null)   - Existing invoice data or null for new
 *   $isEdit      (bool)         - Whether this is an edit form
 *   $errors      (array)        - Associative array of field => error message
 *   $formAction  (string)       - Form action URL
 *   $nonceAction (string)       - Nonce action name
 *   $label       (string)       - Entity label (e.g. "Invoice")
 *   $contracts   (array)        - Contract options: id => "contract_no"
 *   $contract    (array|null)   - Contract data for edit mode (optional)
 *
 * @package Cosiana\Rental
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<div class="wrap">
    <h1><?php echo esc_html($pageTitle); ?></h1>

    <?php include COSIANA_RENTAL_DIR . 'templates/components/notices.php'; ?>

    <form method="post" action="<?php echo esc_url($formAction); ?>">
        <?php wp_nonce_field($nonceAction); ?>

        <?php if ($isEdit): ?>
            <input type="hidden" name="id" value="<?php echo esc_attr((string) ($item['id'] ?? '')); ?>">
        <?php endif; ?>

        <table class="form-table" role="presentation">
            <?php if ($isEdit): ?>
                <tr class="form-field">
                    <th scope="row">
                        <label><?php esc_html_e('Invoice No', 'cosiana-rental'); ?></label>
                    </th>
                    <td>
                        <strong><?php echo esc_html((string) ($item['invoice_no'] ?? '')); ?></strong>
                    </td>
                </tr>
                <tr class="form-field">
                    <th scope="row">
                        <label><?php esc_html_e('Contract', 'cosiana-rental'); ?></label>
                    </th>
                    <td>
                        <strong><?php echo esc_html((string) ($contract['contract_no'] ?? '—')); ?></strong>
                    </td>
                </tr>
            <?php else: ?>
                <?php
                $name = 'contract_id';
                $label = __('Contract', 'cosiana-rental');
                $type = 'select';
                $value = $item['contract_id'] ?? '';
                $required = true;
                $options = $contracts;
                include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
                ?>
            <?php endif; ?>

            <?php
            $name = 'period_start';
            $label = __('Period Start', 'cosiana-rental');
            $type = 'date';
            $value = $item['period_start'] ?? '';
            $required = true;
            $options = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            $name = 'period_end';
            $label = __('Period End', 'cosiana-rental');
            $type = 'date';
            $value = $item['period_end'] ?? '';
            $required = true;
            $options = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            $name = 'total_amount';
            $label = __('Total Amount (VND)', 'cosiana-rental');
            $type = 'number';
            $value = $item['total_amount'] ?? '';
            $required = true;
            $options = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            $name = 'due_date';
            $label = __('Due Date', 'cosiana-rental');
            $type = 'date';
            $value = $item['due_date'] ?? '';
            $required = true;
            $options = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
            ?>

            <?php if ($isEdit): ?>
                <tr class="form-field">
                    <th scope="row">
                        <label><?php esc_html_e('Paid Amount', 'cosiana-rental'); ?></label>
                    </th>
                    <td>
                        <strong><?php echo esc_html(number_format((int) ($item['paid_amount'] ?? 0)) . ' VND'); ?></strong>
                    </td>
                </tr>
                <tr class="form-field">
                    <th scope="row">
                        <label><?php esc_html_e('Status', 'cosiana-rental'); ?></label>
                    </th>
                    <td>
                        <?php
                        $status = (string) ($item['status'] ?? '');
                        include COSIANA_RENTAL_DIR . 'templates/components/status-badge.php';
                        ?>
                    </td>
                </tr>
            <?php endif; ?>
        </table>

        <?php submit_button($isEdit ? sprintf(__('Update %s', 'cosiana-rental'), esc_html($label)) : sprintf(__('Add %s', 'cosiana-rental'), esc_html($label))); ?>
    </form>
</div>
