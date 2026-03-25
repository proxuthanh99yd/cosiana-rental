<?php
/**
 * Template: Contract Form (Add / Edit)
 *
 * Expected variables:
 *   $pageTitle   (string)       - Page heading
 *   $item        (array|null)   - Existing contract data or null for new
 *   $isEdit      (bool)         - Whether this is an edit form
 *   $errors      (array)        - Associative array of field => error message
 *   $formAction  (string)       - Form action URL
 *   $nonceAction (string)       - Nonce action name
 *   $label       (string)       - Entity label (e.g. "Contract")
 *   $units       (array)        - Unit options: id => "code"
 *   $tenants     (array)        - Tenant options: id => "name"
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
                <!-- Read-only fields on edit -->
                <tr class="form-field">
                    <th scope="row">
                        <label><?php esc_html_e('Contract No', 'cosiana-rental'); ?></label>
                    </th>
                    <td>
                        <p><strong><?php echo esc_html((string) ($item['contract_no'] ?? '')); ?></strong></p>
                    </td>
                </tr>
                <tr class="form-field">
                    <th scope="row">
                        <label><?php esc_html_e('Unit', 'cosiana-rental'); ?></label>
                    </th>
                    <td>
                        <p><?php echo esc_html((string) ($item['unit_code'] ?? '')); ?></p>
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
