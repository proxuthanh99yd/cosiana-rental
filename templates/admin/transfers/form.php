<?php
/**
 * Template: Transfer Form (Create only — transfers cannot be edited)
 *
 * Expected variables:
 *   $pageTitle   (string)       - Page heading
 *   $item        (array|null)   - Previously submitted data or null for a fresh form
 *   $isEdit      (bool)         - Always false for transfers; true shows read-only view
 *   $errors      (array)        - Associative array of field => error message
 *   $formAction  (string)       - Form action URL
 *   $nonceAction (string)       - Nonce action name
 *   $label       (string)       - Entity label ("Transfer")
 *   $contracts   (array)        - Active contract options: id => "contract_no (unit_code)"
 *   $units       (array)        - All unit options: id => "code"
 *
 * @package Cosiana\Rental
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<div class="wrap">
    <h1><?php echo esc_html($pageTitle); ?></h1>

    <?php include COSIANA_RENTAL_DIR . 'templates/components/notices.php'; ?>

    <?php if ($isEdit): ?>
        <?php /* Read-only display when $isEdit is true (defensive guard — transfers cannot be edited). */ ?>
        <table class="form-table" role="presentation">
            <tr class="form-field">
                <th scope="row"><label><?php esc_html_e('Contract', 'cosiana-rental'); ?></label></th>
                <td><p><?php echo esc_html((string) ($item['contract_no'] ?? ($item['contract_id'] ?? ''))); ?></p></td>
            </tr>
            <tr class="form-field">
                <th scope="row"><label><?php esc_html_e('From Unit', 'cosiana-rental'); ?></label></th>
                <td><p><?php echo esc_html((string) ($item['from_unit_code'] ?? ($item['from_unit_id'] ?? ''))); ?></p></td>
            </tr>
            <tr class="form-field">
                <th scope="row"><label><?php esc_html_e('To Unit', 'cosiana-rental'); ?></label></th>
                <td><p><?php echo esc_html((string) ($item['to_unit_code'] ?? ($item['to_unit_id'] ?? ''))); ?></p></td>
            </tr>
            <tr class="form-field">
                <th scope="row"><label><?php esc_html_e('Price Difference (VND)', 'cosiana-rental'); ?></label></th>
                <td><p><?php echo esc_html((string) ($item['price_diff'] ?? 0)); ?></p></td>
            </tr>
            <tr class="form-field">
                <th scope="row"><label><?php esc_html_e('Effective Date', 'cosiana-rental'); ?></label></th>
                <td><p><?php echo esc_html((string) ($item['effective_date'] ?? '')); ?></p></td>
            </tr>
        </table>
        <p>
            <a href="<?php echo esc_url(admin_url('admin.php?page=cosiana-rental-transfers')); ?>" class="button">
                <?php esc_html_e('Back to Transfers', 'cosiana-rental'); ?>
            </a>
        </p>
    <?php else: ?>
        <form method="post" action="<?php echo esc_url($formAction); ?>">
            <?php wp_nonce_field($nonceAction); ?>

            <table class="form-table" role="presentation">
                <?php
                // Contract dropdown — active contracts with their current unit codes.
                $name     = 'contract_id';
                $label    = 'Contract';
                $type     = 'select';
                $value    = $item['contract_id'] ?? '';
                $required = true;
                $options  = $contracts;
                include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
                ?>

                <?php
                /*
                 * from_unit_id — hidden field, auto-populated from the selected contract.
                 * It is rendered as a hidden input so the server can validate the pairing.
                 * Admins see the value pre-filled by JavaScript based on the contract selection.
                 */
                ?>
                <tr class="form-field">
                    <th scope="row">
                        <label for="from_unit_id"><?php esc_html_e('From Unit', 'cosiana-rental'); ?></label>
                    </th>
                    <td>
                        <input
                            type="text"
                            id="from_unit_id_display"
                            value="<?php echo esc_attr((string) ($item['from_unit_id'] ?? '')); ?>"
                            class="regular-text"
                            readonly
                            placeholder="<?php esc_attr_e('Auto-populated from selected contract', 'cosiana-rental'); ?>"
                        />
                        <input
                            type="hidden"
                            name="from_unit_id"
                            id="from_unit_id"
                            value="<?php echo esc_attr((string) ($item['from_unit_id'] ?? '')); ?>"
                        />
                        <?php if (!empty($errors['from_unit_id'])): ?>
                            <p class="description error-message" style="color:#d63638;">
                                <?php echo esc_html($errors['from_unit_id']); ?>
                            </p>
                        <?php else: ?>
                            <p class="description">
                                <?php esc_html_e('Automatically set from the selected contract\'s current unit.', 'cosiana-rental'); ?>
                            </p>
                        <?php endif; ?>
                    </td>
                </tr>

                <?php
                // To Unit dropdown — all units available as destination.
                $name     = 'to_unit_id';
                $label    = 'To Unit';
                $type     = 'select';
                $value    = $item['to_unit_id'] ?? '';
                $required = true;
                $options  = $units;
                include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
                ?>

                <?php
                // Price Difference — plain integer, may be negative.
                $name     = 'price_diff';
                $label    = 'Price Difference (VND)';
                $type     = 'number';
                $value    = $item['price_diff'] ?? '0';
                $required = true;
                $options  = [];
                include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
                ?>
                <?php /* Append description row for price_diff */ ?>
                <tr>
                    <th></th>
                    <td>
                        <p class="description">
                            <?php esc_html_e('Price difference. Positive = surcharge, Negative = discount.', 'cosiana-rental'); ?>
                        </p>
                    </td>
                </tr>

                <?php
                // Effective Date.
                $name     = 'effective_date';
                $label    = 'Effective Date';
                $type     = 'date';
                $value    = $item['effective_date'] ?? '';
                $required = true;
                $options  = [];
                include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
                ?>
            </table>

            <?php submit_button('Add ' . esc_html($label)); ?>
        </form>

        <script>
        (function () {
            /**
             * Populate the from_unit_id hidden field when the contract selection changes.
             * The data-unit-id attribute is embedded in each <option> by the inline script below.
             */
            var contractSelect   = document.getElementById('contract_id');
            var fromUnitHidden   = document.getElementById('from_unit_id');
            var fromUnitDisplay  = document.getElementById('from_unit_id_display');

            if (!contractSelect || !fromUnitHidden || !fromUnitDisplay) {
                return;
            }

            function syncFromUnit() {
                var selected = contractSelect.options[contractSelect.selectedIndex];
                var unitId   = selected ? (selected.getAttribute('data-unit-id') || '') : '';
                var unitCode = selected ? (selected.getAttribute('data-unit-code') || '') : '';
                fromUnitHidden.value  = unitId;
                fromUnitDisplay.value = unitCode ? unitCode + ' (ID: ' + unitId + ')' : unitId;
            }

            contractSelect.addEventListener('change', syncFromUnit);
            syncFromUnit();
        }());
        </script>

        <?php
        /*
         * Embed unit-id and unit-code as data attributes on each contract option
         * so the JavaScript above can populate the from_unit_id field without an AJAX call.
         * We do this via a tiny inline script that patches the already-rendered <select>.
         *
         * Contract options are keyed by id, labelled as "CSN-YYYY-NNNN (UnitCode)".
         * We need to extract the unit ID from the contract row. The $contracts array
         * passed from the controller only holds id => label strings, so we need the
         * raw data. We re-query it here in the template via the global $wpdb.
         */
        global $wpdb;
        $contractRows = $wpdb->get_results(
            "SELECT c.id, c.unit_id, u.code AS unit_code
             FROM {$wpdb->prefix}cosiana_contracts c
             LEFT JOIN {$wpdb->prefix}cosiana_units u ON c.unit_id = u.id
             WHERE c.status = 'active'",
            ARRAY_A,
        );
        $contractUnitMap = [];
        if (is_array($contractRows)) {
            foreach ($contractRows as $cr) {
                $contractUnitMap[(int) $cr['id']] = [
                    'unit_id'   => (int) $cr['unit_id'],
                    'unit_code' => (string) $cr['unit_code'],
                ];
            }
        }
        ?>
        <script>
        (function () {
            var map = <?php echo wp_json_encode($contractUnitMap); ?>;
            var sel = document.getElementById('contract_id');
            if (!sel) { return; }

            Array.prototype.forEach.call(sel.options, function (opt) {
                var id = parseInt(opt.value, 10);
                if (map[id]) {
                    opt.setAttribute('data-unit-id',   map[id].unit_id);
                    opt.setAttribute('data-unit-code', map[id].unit_code);
                }
            });

            // Trigger once to pre-fill on page load (handles re-display after validation errors).
            sel.dispatchEvent(new Event('change'));
        }());
        </script>
    <?php endif; ?>
</div>
