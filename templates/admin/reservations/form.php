<?php
/**
 * Template: Reservation Form (Add / Edit)
 *
 * Expected variables:
 *   $pageTitle   (string)       - Page heading
 *   $item        (array|null)   - Existing reservation data or null for new
 *   $isEdit      (bool)         - Whether this is an edit form
 *   $errors      (array)        - Associative array of field => error message
 *   $formAction  (string)       - Form action URL
 *   $nonceAction (string)       - Nonce action name
 *   $label       (string)       - Entity label (e.g. "Reservation")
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

            $name = 'end_date';
            $label = __('End Date', 'cosiana-rental');
            $type = 'date';
            $value = $item['end_date'] ?? '';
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

        <?php
        $entityLabel = __('Reservation', 'cosiana-rental');
        submit_button($isEdit ? sprintf(__('Update %s', 'cosiana-rental'), esc_html($entityLabel)) : sprintf(__('Add %s', 'cosiana-rental'), esc_html($entityLabel)));
        ?>
    </form>
</div>
