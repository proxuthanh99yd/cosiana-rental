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

                <?php
                // VNPay payment link — only show for payable invoices when gateway is configured
                $vnpayStatus = (string) ($item['status'] ?? '');
                $vnpayConfigured = \Cosiana\Gateway\VnpayConfig::fromConstants()->isConfigured();
                if ($vnpayConfigured && in_array($vnpayStatus, ['pending', 'partial'], true)):
                    $remaining = (int) ($item['total_amount'] ?? 0)
                        - (int) ($item['paid_amount'] ?? 0)
                        - (int) ($item['deposit_applied_amount'] ?? 0);
                ?>
                <tr class="form-field">
                    <th scope="row">
                        <label><?php esc_html_e('VNPay', 'cosiana-rental'); ?></label>
                    </th>
                    <td>
                        <button type="button" class="button button-primary" id="cosiana-vnpay-create-link">
                            <?php esc_html_e('Create Payment Link', 'cosiana-rental'); ?>
                        </button>
                        <span class="spinner" id="cosiana-vnpay-spinner" style="float:none;"></span>

                        <div id="cosiana-vnpay-result" style="display:none; margin-top: 10px;">
                            <p class="description">
                                <?php esc_html_e('Remaining:', 'cosiana-rental'); ?>
                                <strong><?php echo esc_html(number_format($remaining) . ' VND'); ?></strong>
                            </p>
                            <div style="display:flex; align-items:center; gap:8px; margin-top:6px;">
                                <input type="text" id="cosiana-vnpay-url" readonly class="regular-text" style="flex:1; max-width:500px;" />
                                <button type="button" class="button" id="cosiana-vnpay-copy">
                                    <?php esc_html_e('Copy', 'cosiana-rental'); ?>
                                </button>
                            </div>
                            <p class="description" style="margin-top:4px;">
                                <span id="cosiana-vnpay-txn-ref"></span>
                            </p>
                        </div>

                        <div id="cosiana-vnpay-error" style="display:none; margin-top:8px; color:#d63638;"></div>
                    </td>
                </tr>
                <?php endif; ?>
            <?php endif; ?>
        </table>

        <?php submit_button($isEdit ? sprintf(__('Update %s', 'cosiana-rental'), esc_html($label)) : sprintf(__('Add %s', 'cosiana-rental'), esc_html($label))); ?>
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

    <?php if ($isEdit): ?>
    <script>
    (function() {
        var btn = document.getElementById('cosiana-vnpay-create-link');
        if (!btn) return;

        var spinner = document.getElementById('cosiana-vnpay-spinner');
        var resultBox = document.getElementById('cosiana-vnpay-result');
        var urlInput = document.getElementById('cosiana-vnpay-url');
        var txnRefSpan = document.getElementById('cosiana-vnpay-txn-ref');
        var copyBtn = document.getElementById('cosiana-vnpay-copy');
        var errorBox = document.getElementById('cosiana-vnpay-error');
        var l10n = (typeof cosianaL10n !== 'undefined') ? cosianaL10n : {};

        btn.addEventListener('click', function() {
            btn.disabled = true;
            spinner.classList.add('is-active');
            errorBox.style.display = 'none';
            resultBox.style.display = 'none';

            var formData = new FormData();
            formData.append('action', 'cosiana_vnpay_create_link');
            formData.append('_nonce', l10n.vnpayNonce || '');
            formData.append('invoice_id', <?php echo (int) ($item['id'] ?? 0); ?>);

            fetch(l10n.ajaxUrl || '', {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
            })
            .then(function(r) { return r.json(); })
            .then(function(json) {
                spinner.classList.remove('is-active');
                btn.disabled = false;

                if (json.success && json.data) {
                    urlInput.value = json.data.url;
                    txnRefSpan.textContent = 'Ref: ' + json.data.txn_ref;
                    resultBox.style.display = '';
                } else {
                    errorBox.textContent = (json.data && json.data.message) || 'Error';
                    errorBox.style.display = '';
                }
            })
            .catch(function() {
                spinner.classList.remove('is-active');
                btn.disabled = false;
                errorBox.textContent = l10n.networkError || 'Network error.';
                errorBox.style.display = '';
            });
        });

        if (copyBtn) {
            copyBtn.addEventListener('click', function() {
                urlInput.select();
                urlInput.setSelectionRange(0, 99999);
                navigator.clipboard.writeText(urlInput.value).then(function() {
                    var orig = copyBtn.textContent;
                    copyBtn.textContent = 'Copied!';
                    setTimeout(function() { copyBtn.textContent = orig; }, 2000);
                });
            });
        }
    })();
    </script>
    <?php endif; ?>
</div>
