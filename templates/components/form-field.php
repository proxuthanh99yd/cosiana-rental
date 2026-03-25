<?php
/**
 * Template: Form Field
 *
 * Renders a single form-table row.
 *
 * Expected variables:
 *   $name     (string) - Field name attribute
 *   $label    (string) - Field label text
 *   $type     (string) - Input type: text, number, select, textarea, date, email
 *   $value    (mixed)  - Current field value
 *   $required (bool)   - Whether the field is required
 *   $options  (array)  - Key-value pairs for select options (optional)
 *   $errors   (array)  - Associative array of field errors (optional)
 *
 * @package Cosiana\Rental
 */

$hasError = !empty($errors[$name]);
$requiredMark = $required ? ' <span class="required">*</span>' : '';
?>
<tr class="form-field<?php echo $hasError ? ' form-invalid' : ''; ?>">
    <th scope="row">
        <label for="<?php echo esc_attr($name); ?>"><?php echo esc_html($label) . $requiredMark; ?></label>
    </th>
    <td>
        <?php
        switch ($type) {
            case 'textarea':
                printf(
                    '<textarea name="%s" id="%s" rows="5" cols="40" class="large-text">%s</textarea>',
                    esc_attr($name),
                    esc_attr($name),
                    esc_textarea($value ?? ''),
                );
                break;
            case 'select':
                printf('<select name="%s" id="%s">', esc_attr($name), esc_attr($name));
                echo '<option value="">' . esc_html__('— Select —', 'cosiana-rental') . '</option>';
                foreach (($options ?? []) as $optVal => $optLabel) {
                    printf(
                        '<option value="%s"%s>%s</option>',
                        esc_attr((string) $optVal),
                        selected($value ?? '', (string) $optVal, false),
                        esc_html($optLabel),
                    );
                }
                echo '</select>';
                break;
            default: // text, number, date, email
                printf(
                    '<input type="%s" name="%s" id="%s" value="%s" class="regular-text" />',
                    esc_attr($type),
                    esc_attr($name),
                    esc_attr($name),
                    esc_attr($value ?? ''),
                );
                break;
        }
        if ($hasError) {
            printf(
                '<p class="description error-message" style="color:#d63638;">%s</p>',
                esc_html($errors[$name]),
            );
        }
        ?>
    </td>
</tr>
