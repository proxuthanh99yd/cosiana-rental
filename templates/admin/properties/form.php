<?php
/**
 * Template: Property Form (Add / Edit)
 *
 * Expected variables:
 *   $pageTitle   (string)       - Page heading
 *   $item        (array|null)   - Existing property data or null for new
 *   $isEdit      (bool)         - Whether this is an edit form
 *   $errors      (array)        - Associative array of field => error message
 *   $formAction  (string)       - Form action URL
 *   $nonceAction (string)       - Nonce action name
 *   $label       (string)       - Entity label (e.g. "Property")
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
            $name = 'name';
            $label = __('Name', 'cosiana-rental');
            $type = 'text';
            $value = $item['name'] ?? '';
            $required = true;
            $options = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            $name = 'address';
            $label = __('Address', 'cosiana-rental');
            $type = 'textarea';
            $value = $item['address'] ?? '';
            $required = false;
            $options = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
            ?>
        </table>

        <?php
        $entityLabel = __('Property', 'cosiana-rental');
        submit_button($isEdit ? sprintf(__('Update %s', 'cosiana-rental'), esc_html($entityLabel)) : sprintf(__('Add %s', 'cosiana-rental'), esc_html($entityLabel)));
        ?>
    </form>
</div>
