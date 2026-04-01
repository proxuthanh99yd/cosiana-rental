<?php
/**
 * Template: Settings Form
 *
 * Expected variables:
 *   $pageTitle (string)
 *   $settings  (array) — merged defaults + saved options
 *
 * @package Cosiana\Rental
 */

defined('ABSPATH') || exit;
?>
<div class="wrap">
    <h1><?php echo esc_html($pageTitle); ?></h1>

    <?php include COSIANA_RENTAL_DIR . 'templates/components/notices.php'; ?>

    <form method="post" action="<?php echo esc_url(admin_url('admin.php?page=cosiana-rental-settings&action=save')); ?>">
        <?php wp_nonce_field('cosiana_settings'); ?>

        <h2 class="title"><?php esc_html_e('Invoice Due Reminders', 'cosiana-rental'); ?></h2>
        <p class="description">
            <?php esc_html_e('Configure automatic email reminders sent to tenants before invoice due dates.', 'cosiana-rental'); ?>
        </p>

        <table class="form-table" role="presentation">
            <tr>
                <th scope="row">
                    <?php esc_html_e('Enable Email Reminders', 'cosiana-rental'); ?>
                </th>
                <td>
                    <label>
                        <input type="checkbox" name="reminder_email_enabled" value="1"
                               <?php checked(!empty($settings['reminder_email_enabled'])); ?>>
                        <?php esc_html_e('Send email reminders to tenants before invoice due dates', 'cosiana-rental'); ?>
                    </label>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="reminder_days"><?php esc_html_e('Reminder Days', 'cosiana-rental'); ?></label>
                </th>
                <td>
                    <input type="text" name="reminder_days" id="reminder_days"
                           value="<?php echo esc_attr($settings['reminder_days']); ?>"
                           class="regular-text"
                           placeholder="7,3,1">
                    <p class="description">
                        <?php esc_html_e('Comma-separated list of days before due date to send reminders. Example: 7,3,1 means send reminders 7 days, 3 days, and 1 day before the due date.', 'cosiana-rental'); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="reminder_email_subject"><?php esc_html_e('Email Subject', 'cosiana-rental'); ?></label>
                </th>
                <td>
                    <input type="text" name="reminder_email_subject" id="reminder_email_subject"
                           value="<?php echo esc_attr($settings['reminder_email_subject']); ?>"
                           class="large-text"
                           placeholder="<?php echo esc_attr('Nhắc nhở thanh toán hoá đơn {invoice_no}'); ?>">
                    <p class="description">
                        <?php
                        printf(
                            /* translators: %s: available tokens */
                            esc_html__('Available tokens: %s', 'cosiana-rental'),
                            '<code>{invoice_no}</code>, <code>{days_before}</code>',
                        );
                        ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="reminder_email_from_name"><?php esc_html_e('From Name', 'cosiana-rental'); ?></label>
                </th>
                <td>
                    <input type="text" name="reminder_email_from_name" id="reminder_email_from_name"
                           value="<?php echo esc_attr($settings['reminder_email_from_name']); ?>"
                           class="regular-text"
                           placeholder="Cosiana Rental">
                    <p class="description">
                        <?php esc_html_e('The sender name displayed in reminder emails.', 'cosiana-rental'); ?>
                    </p>
                </td>
            </tr>
        </table>

        <?php submit_button(__('Save Settings', 'cosiana-rental')); ?>
    </form>
</div>
