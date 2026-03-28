<?php
/**
 * Template: Unit Form (Add / Edit)
 *
 * Expected variables:
 *   $pageTitle   (string)       - Page heading
 *   $item        (array|null)   - Existing unit data or null for new
 *   $isEdit      (bool)         - Whether this is an edit form
 *   $errors      (array)        - Associative array of field => error message
 *   $formAction  (string)       - Form action URL
 *   $nonceAction (string)       - Nonce action name
 *   $label       (string)       - Entity label (e.g. "Unit")
 *   $roomTypes   (array)        - Room type options: id => "RoomTypeName (PropertyName)"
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
            $name = 'room_type_id';
            $label = __('Room Type', 'cosiana-rental');
            $type = 'select';
            $value = $item['room_type_id'] ?? '';
            $required = true;
            $options = $roomTypes;
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            $name = 'code';
            $label = __('Code', 'cosiana-rental');
            $type = 'text';
            $value = $item['code'] ?? '';
            $required = true;
            $options = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
            ?>
        </table>

        <?php
        $entityLabel = __('Unit', 'cosiana-rental');
        submit_button($isEdit ? sprintf(__('Update %s', 'cosiana-rental'), esc_html($entityLabel)) : sprintf(__('Add %s', 'cosiana-rental'), esc_html($entityLabel)));
        ?>
    </form>
</div>
