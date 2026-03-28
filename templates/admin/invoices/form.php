<?php
/**
 * Template: Invoice Form (Add / Edit)
 *
 * Expected variables:
 *   $pageTitle   (string)       - Page heading
 *   $item        (array|null)   - Existing invoice data or null for new
 *   $isEdit      (bool)         - Whether this is an edit form
 *   $errors      (array)        - Associative array of field => error message
 *   $formAction  (string)       - Form action URL
 *   $nonceAction (string)       - Nonce action name
 *   $label       (string)       - Entity label (e.g. "Invoice")
 *   $contracts   (array)        - Contract options: id => "contract_no"
 *   $contract    (array|null)   - Contract data for edit mode (optional)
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
            <?php if ($isEdit): ?>
                <tr class="form-field">
                    <th scope="row">
                        <label><?php esc_html_e('Invoice No', 'cosiana-rental'); ?></label>
                    </th>
                    <td>
                        <strong><?php echo esc_html((string) ($item['invoice_no'] ?? '')); ?></strong>
                    </td>
                </tr>
                <tr class="form-field">
                    <th scope="row">
                        <label><?php esc_html_e('Contract', 'cosiana-rental'); ?></label>
                    </th>
                    <td>
                        <strong><?php echo esc_html((string) ($contract['contract_no'] ?? '—')); ?></strong>
                    </td>
                </tr>
                <tr class="form-field">
                    <th scope="row">
                        <label><?php esc_html_e('Type', 'cosiana-rental'); ?></label>
                    </th>
                    <td>
                        <?php
                        $typeLabels = [
                            'deposit'    => __('Deposit', 'cosiana-rental'),
                            'rent'       => __('Rent', 'cosiana-rental'),
                            'adjustment' => __('Adjustment', 'cosiana-rental'),
                        ];
                        $typeVal = (string) ($item['type'] ?? 'rent');
                        ?>
                        <strong><?php echo esc_html($typeLabels[$typeVal] ?? ucfirst($typeVal)); ?></strong>
                    </td>
                </tr>
            <?php else: ?>
                <?php
                $name = 'contract_id';
                $label = __('Contract', 'cosiana-rental');
                $type = 'select';
                $value = $item['contract_id'] ?? '';
                $required = true;
                $options = $contracts;
                include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
                ?>

                <tr class="form-field" id="cosiana-contract-info-row" style="display:none;">
                    <th scope="row">
                        <label><?php esc_html_e('Contract Info', 'cosiana-rental'); ?></label>
                    </th>
                    <td>
                        <div id="cosiana-contract-info"></div>
                    </td>
                </tr>

                <?php
                $name = 'type';
                $label = __('Type', 'cosiana-rental');
                $type = 'select';
                $value = $item['type'] ?? 'rent';
                $required = true;
                $options = [
                    'rent'       => __('Rent', 'cosiana-rental'),
                    'deposit'    => __('Deposit', 'cosiana-rental'),
                    'adjustment' => __('Adjustment', 'cosiana-rental'),
                ];
                include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
                ?>
            <?php endif; ?>

            <?php
            $name = 'period_start';
            $label = __('Period Start', 'cosiana-rental');
            $type = 'date';
            $value = $item['period_start'] ?? '';
            $required = true;
            $options = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            $name = 'period_end';
            $label = __('Period End', 'cosiana-rental');
            $type = 'date';
            $value = $item['period_end'] ?? '';
            $required = true;
            $options = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            $name = 'total_amount';
            $label = __('Total Amount (VND)', 'cosiana-rental');
            $type = 'number';
            $value = $item['total_amount'] ?? '';
            $required = true;
            $options = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';

            $name = 'due_date';
            $label = __('Due Date', 'cosiana-rental');
            $type = 'date';
            $value = $item['due_date'] ?? '';
            $required = true;
            $options = [];
            include COSIANA_RENTAL_DIR . 'templates/components/form-field.php';
            ?>

            <?php if ($isEdit): ?>
                <tr class="form-field">
                    <th scope="row">
                        <label><?php esc_html_e('Paid Amount', 'cosiana-rental'); ?></label>
                    </th>
                    <td>
                        <strong><?php echo esc_html(number_format((int) ($item['paid_amount'] ?? 0)) . ' VND'); ?></strong>
                    </td>
                </tr>
                <tr class="form-field">
                    <th scope="row">
                        <label><?php esc_html_e('Status', 'cosiana-rental'); ?></label>
                    </th>
                    <td>
                        <?php
                        $status = (string) ($item['status'] ?? '');
                        include COSIANA_RENTAL_DIR . 'templates/components/status-badge.php';
                        ?>
                    </td>
                </tr>
            <?php endif; ?>
        </table>

        <?php
        $entityLabel = __('Invoice', 'cosiana-rental');
        submit_button($isEdit ? sprintf(__('Update %s', 'cosiana-rental'), esc_html($entityLabel)) : sprintf(__('Add %s', 'cosiana-rental'), esc_html($entityLabel)));
        ?>
    </form>

    <?php if (!$isEdit): ?>
    <script>
    (function() {
        var contractSelect = document.getElementById('contract_id');
        var typeSelect = document.getElementById('type');
        var totalInput = document.getElementById('total_amount');
        var periodStart = document.getElementById('period_start');
        var periodEnd = document.getElementById('period_end');
        var dueDate = document.getElementById('due_date');
        var infoRow = document.getElementById('cosiana-contract-info-row');
        var infoBox = document.getElementById('cosiana-contract-info');

        if (!contractSelect) return;

        var contractCache = {};

        contractSelect.addEventListener('change', function() {
            var cid = contractSelect.value;
            if (!cid) {
                if (infoRow) infoRow.style.display = 'none';
                return;
            }

            if (contractCache[cid]) {
                applyContractInfo(contractCache[cid]);
                return;
            }

            var l10n = (typeof cosianaL10n !== 'undefined') ? cosianaL10n : {};
            var url = (l10n.ajaxUrl || '') + '?action=cosiana_contract_info&contract_id=' + cid + '&_nonce=' + encodeURIComponent(l10n.invoiceFormNonce || '');

            fetch(url, { credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(json) {
                    if (!json.success) return;
                    contractCache[cid] = json.data;
                    applyContractInfo(json.data);
                });
        });

        function applyContractInfo(data) {
            var fmt = function(n) { return Number(n).toLocaleString('vi-VN') + ' VND'; };

            // Show contract info
            if (infoBox && infoRow) {
                infoBox.innerHTML =
                    '<p class="description">' +
                    '<strong>' + escHtml(data.contract_no) + '</strong> — ' +
                    '<?php echo esc_js(__('Rent:', 'cosiana-rental')); ?> ' + fmt(data.rent_amount) +
                    ' | <?php echo esc_js(__('Period:', 'cosiana-rental')); ?> ' + escHtml(data.start_date) + ' ~ ' + escHtml(data.end_date) +
                    ' | <?php echo esc_js(__('Deposit:', 'cosiana-rental')); ?> ' + fmt(data.deposit_amount) +
                    '</p>';
                infoRow.style.display = '';
            }

            var selectedType = typeSelect ? typeSelect.value : 'rent';

            // Auto-fill amount based on type
            if (totalInput && !totalInput.value) {
                if (selectedType === 'deposit') {
                    totalInput.value = data.deposit_amount;
                } else {
                    totalInput.value = data.rent_amount;
                }
            }

            // Auto-fill period dates if empty
            if (periodStart && !periodStart.value && data.start_date) {
                periodStart.value = data.start_date;
            }
            if (periodEnd && !periodEnd.value && data.end_date) {
                periodEnd.value = data.end_date;
            }

            // Auto-fill due date = period_start if empty
            if (dueDate && !dueDate.value && periodStart && periodStart.value) {
                dueDate.value = periodStart.value;
            }
        }

        // When type changes, update total_amount from cached contract
        if (typeSelect) {
            typeSelect.addEventListener('change', function() {
                var cid = contractSelect.value;
                if (!cid || !contractCache[cid]) return;
                var data = contractCache[cid];

                if (typeSelect.value === 'deposit') {
                    totalInput.value = data.deposit_amount;
                } else {
                    totalInput.value = data.rent_amount;
                }
            });
        }

        function escHtml(s) {
            var d = document.createElement('div');
            d.appendChild(document.createTextNode(s || ''));
            return d.innerHTML;
        }
    })();
    </script>
    <?php endif; ?>
</div>
