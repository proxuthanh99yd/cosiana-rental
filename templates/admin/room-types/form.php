<?php
/**
 * Template: Room Type Form (Add / Edit)
 *
 * Expected variables:
 *   $pageTitle   (string)       - Page heading
 *   $item        (array|null)   - Existing room type data or null for new
 *   $isEdit      (bool)         - Whether this is an edit form
 *   $errors      (array)        - Associative array of field => error message
 *   $formAction  (string)       - Form action URL
 *   $nonceAction (string)       - Nonce action name
 *   $label       (string)       - Entity label (e.g. "Room Type")
 *   $properties  (array)        - Property options: id => name
 *
 * @package Cosiana\Rental
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$entityLabel = $label;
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
            $name = 'property_id';
            $label = __('Property', 'cosiana-rental');
            $type = 'select';
            $value = $item['property_id'] ?? '';
            $required = true;
            $options = $properties;
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            $name = 'name';
            $label = __('Name', 'cosiana-rental');
            $type = 'text';
            $value = $item['name'] ?? '';
            $required = true;
            $options = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            $name = 'price_type';
            $label = __('Price Type', 'cosiana-rental');
            $type = 'select';
            $value = $item['price_type'] ?? 'monthly';
            $required = true;
            $options = [
                'monthly' => __('Monthly', 'cosiana-rental'),
                'daily'   => __('Daily', 'cosiana-rental'),
            ];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            $name = 'base_price';
            $label = __('Base Price (VND)', 'cosiana-rental');
            $type = 'number';
            $value = $item['base_price'] ?? '';
            $required = true;
            $options = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
            ?>
        </table>

        <?php
        // Render ACF custom fields (if ACF is active and field groups assigned)
        if ($isEdit && !empty($item['id'])) {
            \Cosiana\Integrations\AcfRoomTypeIntegration::renderFields(
                (int) $item['id']
            );
        }
        ?>

        <?php submit_button($isEdit ? sprintf(__('Update %s', 'cosiana-rental'), esc_html($entityLabel)) : sprintf(__('Add %s', 'cosiana-rental'), esc_html($entityLabel))); ?>
    </form>
</div>
