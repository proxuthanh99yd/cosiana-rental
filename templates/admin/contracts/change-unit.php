<?php
/**
 * Template: Change Unit (Transfer / Upgrade / Downgrade) — Card Layout
 *
 * Expected variables:
 *   $pageTitle      (string)  - Page heading
 *   $item           (array)   - Current contract data
 *   $errors         (array)   - Associative array of field => error message
 *   $formAction     (string)  - Form action URL
 *   $nonceAction    (string)  - Nonce action name
 *   $availableUnits (array)   - Available unit options: id => "code — RoomType (base_price VND)"
 *
 * @package Cosiana\Rental
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<div class="wrap">
    <h1><?php echo esc_html($pageTitle); ?></h1>

    <?php include COSIANA_RENTAL_DIR . 'templates/components/notices.php'; ?>

    <p style="margin-bottom: 16px;">
        <a href="<?php echo esc_url(admin_url('admin.php?page=cosiana-rental-contracts&action=edit&id=' . (int) ($item['id'] ?? 0))); ?>">
            &larr; <?php esc_html_e('Back to Contract', 'cosiana-rental'); ?>
        </a>
    </p>

    <div id="cosiana-change-unit-form"
         data-current-rent="<?php echo esc_attr((string) (int) ($item['rent_amount'] ?? 0)); ?>"
         data-contract-end-date="<?php echo esc_attr((string) ($item['end_date'] ?? '')); ?>"
         style="max-width: 720px;">

        <!-- Current Contract Info -->
        <div class="cosiana-panel">
            <div class="cosiana-panel-header">
                <h2><?php esc_html_e('Current Contract', 'cosiana-rental'); ?></h2>
            </div>
            <div class="cosiana-panel-body">
                <div class="cosiana-form-row">
                    <div class="cosiana-form-group">
                        <label class="cosiana-form-label"><?php esc_html_e('Contract No', 'cosiana-rental'); ?></label>
                        <div class="cosiana-form-static"><strong><?php echo esc_html((string) ($item['contract_no'] ?? '')); ?></strong></div>
                    </div>
                    <div class="cosiana-form-group">
                        <label class="cosiana-form-label"><?php esc_html_e('Tenant', 'cosiana-rental'); ?></label>
                        <div class="cosiana-form-static"><?php echo esc_html((string) ($item['tenant_name'] ?? '')); ?></div>
                    </div>
                </div>
                <div class="cosiana-form-row">
                    <div class="cosiana-form-group">
                        <label class="cosiana-form-label"><?php esc_html_e('Current Unit', 'cosiana-rental'); ?></label>
                        <div class="cosiana-form-static"><strong><?php echo esc_html((string) ($item['unit_code'] ?? '')); ?></strong></div>
                    </div>
                    <div class="cosiana-form-group">
                        <label class="cosiana-form-label"><?php esc_html_e('Current Rent', 'cosiana-rental'); ?></label>
                        <div class="cosiana-form-static"><?php echo esc_html(number_format((int) ($item['rent_amount'] ?? 0))); ?> VND</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- New Unit Form -->
        <div class="cosiana-panel">
            <div class="cosiana-panel-header">
                <h2><?php esc_html_e('New Unit', 'cosiana-rental'); ?></h2>
            </div>
            <div class="cosiana-panel-body">
                <form method="post" action="<?php echo esc_url($formAction); ?>">
                    <?php wp_nonce_field($nonceAction); ?>

                    <div class="cosiana-form-group">
                        <label class="cosiana-form-label" for="to_unit_id"><?php esc_html_e('New Unit', 'cosiana-rental'); ?> <span class="required">*</span></label>
                        <select name="to_unit_id" id="to_unit_id">
                            <option value=""><?php esc_html_e('— Select —', 'cosiana-rental'); ?></option>
                            <?php foreach ($availableUnits as $unitId => $unitLabel): ?>
                                <option value="<?php echo esc_attr((string) $unitId); ?>">
                                    <?php echo esc_html($unitLabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!empty($errors['to_unit_id'])): ?>
                            <p class="cosiana-form-error"><?php echo esc_html($errors['to_unit_id']); ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="cosiana-form-row">
                        <div class="cosiana-form-group">
                            <label class="cosiana-form-label" for="new_rent"><?php esc_html_e('New Rent Amount (VND)', 'cosiana-rental'); ?> <span class="required">*</span></label>
                            <input type="number" name="new_rent" id="new_rent" value="" min="1" />
                            <?php if (!empty($errors['new_rent'])): ?>
                                <p class="cosiana-form-error"><?php echo esc_html($errors['new_rent']); ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="cosiana-form-group">
                            <label class="cosiana-form-label" for="effective_date"><?php esc_html_e('Effective Date', 'cosiana-rental'); ?> <span class="required">*</span></label>
                            <input type="date" name="effective_date" id="effective_date" value="<?php echo esc_attr(wp_date('Y-m-d')); ?>" />
                            <?php if (!empty($errors['effective_date'])): ?>
                                <p class="cosiana-form-error"><?php echo esc_html($errors['effective_date']); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="cosiana-form-group">
                        <label class="cosiana-form-label"><?php esc_html_e('Price Difference', 'cosiana-rental'); ?></label>
                        <div class="cosiana-form-static" id="cosiana-price-diff">&mdash;</div>
                    </div>

                    <!-- Adjustment Invoice Preview -->
                    <div class="cosiana-preview-box">
                        <h3 style="margin-top: 0;"><?php esc_html_e('Adjustment Invoice Preview', 'cosiana-rental'); ?></h3>
                        <table class="widefat">
                            <tbody>
                                <tr>
                                    <th><?php esc_html_e('Remaining days', 'cosiana-rental'); ?></th>
                                    <td id="cosiana-preview-days">&mdash;</td>
                                </tr>
                                <tr>
                                    <th><?php esc_html_e('Period', 'cosiana-rental'); ?></th>
                                    <td id="cosiana-preview-period">&mdash;</td>
                                </tr>
                                <tr>
                                    <th><?php esc_html_e('Prorated amount', 'cosiana-rental'); ?></th>
                                    <td id="cosiana-preview-amount">&mdash;</td>
                                </tr>
                            </tbody>
                        </table>
                        <p class="description" style="margin-top: 8px;">
                            <?php esc_html_e('This adjustment invoice will be created automatically when the unit change is confirmed.', 'cosiana-rental'); ?>
                        </p>
                    </div>

                    <?php submit_button(__('Change Unit', 'cosiana-rental')); ?>
                </form>
            </div>
        </div>
    </div>
</div>
