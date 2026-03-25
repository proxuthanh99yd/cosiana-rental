<?php
/**
 * Template: Tenant Form (Create / Edit)
 *
 * Expected variables:
 *   $pageTitle   (string)
 *   $tenant      (array|null)       - Existing tenant data or null for create
 *   $nonceAction (string)
 *   $slug        (string)
 *   $errors      (array)            - Validation errors ['field' => ['msg', ...]]
 *   $formData    (array)            - Submitted form data (for re-populating on error)
 *
 * @package Cosiana\Rental
 */

defined('ABSPATH') || exit;

// Determine field values: formData (re-submission) > tenant (edit) > empty (create)
$val = static function (string $field) use ($formData, $tenant): string {
    if (isset($formData[$field]) && $formData[$field] !== '') {
        return (string) $formData[$field];
    }
    if ($tenant !== null && isset($tenant[$field])) {
        return (string) $tenant[$field];
    }
    return '';
};

// Flatten validation errors to single messages per field for the form-field component.
$flatErrors = [];
foreach ($errors as $field => $messages) {
    $flatErrors[$field] = is_array($messages) ? implode(' ', $messages) : (string) $messages;
}

$isEdit = $tenant !== null;
$actionUrl = $isEdit
    ? admin_url('admin.php?page=' . $slug . '&action=edit&id=' . (int) $tenant['id'])
    : admin_url('admin.php?page=' . $slug . '&action=new');
?>
<div class="wrap">
    <?php include COSIANA_RENTAL_DIR . 'templates/components/notices.php'; ?>

    <h1><?php echo esc_html($pageTitle); ?></h1>

    <form method="post" action="<?php echo esc_url($actionUrl); ?>">
        <?php wp_nonce_field($nonceAction); ?>

        <table class="form-table" role="presentation">
            <?php
            // Name (required)
            $name = 'name';
            $label = __('Name', 'cosiana-rental');
            $type = 'text';
            $value = $val('name');
            $required = true;
            $options = [];
            $errors = $flatErrors;
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            // Phone
            $name = 'phone';
            $label = __('Phone', 'cosiana-rental');
            $type = 'text';
            $value = $val('phone');
            $required = false;
            $options = [];
            $errors = $flatErrors;
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            // Email
            $name = 'email';
            $label = __('Email', 'cosiana-rental');
            $type = 'email';
            $value = $val('email');
            $required = false;
            $options = [];
            $errors = $flatErrors;
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            // ID Number
            $name = 'id_number';
            $label = __('ID Number', 'cosiana-rental');
            $type = 'text';
            $value = $val('id_number');
            $required = false;
            $options = [];
            $errors = $flatErrors;
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
            ?>
        </table>

        <p class="description" style="margin-top: -10px; margin-bottom: 16px;">
            <?php esc_html_e('ID number is encrypted at rest.', 'cosiana-rental'); ?>
        </p>

        <?php
        submit_button(
            $isEdit
                ? __('Update Tenant', 'cosiana-rental')
                : __('Add Tenant', 'cosiana-rental')
        );
        ?>
    </form>
</div>
