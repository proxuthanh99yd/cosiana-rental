<?php
/**
 * Template: Override Availability Form
 *
 * Expected variables:
 *   $pageTitle   (string)       - Page heading
 *   $errors      (array)        - Associative array of field => error message
 *   $formAction  (string)       - Form action URL
 *   $nonceAction (string)       - Nonce action name
 *   $units       (array)        - Unit options: id => code
 *   $item        (array|null)   - Previous form data or null
 *
 * @package Cosiana\Rental
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<div class="wrap">
    <h1><?php echo esc_html($pageTitle); ?></h1>

    <?php include COSIANA_RENTAL_DIR . 'templates/components/notices.php'; ?>

    <?php if (!empty($errors['general'])): ?>
        <div class="notice notice-error">
            <p><?php echo esc_html($errors['general']); ?></p>
        </div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url($formAction); ?>">
        <?php wp_nonce_field($nonceAction); ?>

        <table class="form-table" role="presentation">
            <?php
            $name = 'unit_id';
            $label = __('Unit', 'cosiana-rental');
            $type = 'select';
            $value = $item['unit_id'] ?? '';
            $required = true;
            $options = $units;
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

            $name = 'status';
            $label = __('Status', 'cosiana-rental');
            $type = 'select';
            $value = $item['status'] ?? '';
            $required = true;
            $options = [
                'available' => __('Available', 'cosiana-rental'),
                'reserved'  => __('Reserved', 'cosiana-rental'),
                'occupied'  => __('Occupied', 'cosiana-rental'),
            ];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
            ?>
        </table>

        <?php submit_button(__('Apply Override', 'cosiana-rental')); ?>
    </form>
</div>
