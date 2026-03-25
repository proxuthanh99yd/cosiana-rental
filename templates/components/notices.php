<?php
/**
 * Template: Admin Notices
 *
 * Reads transient notices and displays them as WordPress admin notices.
 *
 * @package Cosiana\Rental
 */

$notices = get_transient('cosiana_rental_notices');
if ($notices) {
    delete_transient('cosiana_rental_notices');
    foreach ($notices as $notice) {
        $type = esc_attr($notice['type']); // 'success', 'error', 'warning', 'info'
        $message = esc_html($notice['message']);
        printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $type, $message);
    }
}
?>
