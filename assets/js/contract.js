/* Cosiana Rental — Contract & Invoice Scripts */
(function() {
    'use strict';

    var cosianaToast = window.cosianaToast;
    var escHtmlGlobal = window.escHtmlGlobal;

    document.addEventListener('DOMContentLoaded', function() {
        initChangeUnitCalculator();
        initFormValidation();
        initQuickPay();
        initRefund();
        initContractDuration();
        initCreateInvoice();
        initChangeUnitModal();
    });

    /**
     * Change-unit price calculator + adjustment invoice preview.
     */
    function initChangeUnitCalculator() {
        var wrapper = document.getElementById('cosiana-change-unit-form');
        if (!wrapper) {
            return;
        }

        var currentRent = parseInt(wrapper.dataset.currentRent, 10) || 0;
        var contractEndDate = wrapper.dataset.contractEndDate || '';
        var newRentInput = document.getElementById('new_rent');
        var effectiveDateInput = document.getElementById('effective_date');
        var diffDisplay = document.getElementById('cosiana-price-diff');
        var previewDays = document.getElementById('cosiana-preview-days');
        var previewPeriod = document.getElementById('cosiana-preview-period');
        var previewAmount = document.getElementById('cosiana-preview-amount');

        function formatNumber(n) {
            return n.toLocaleString('vi-VN');
        }

        function updateDiff() {
            var newRent = parseInt(newRentInput.value, 10) || 0;
            var diff = newRent - currentRent;

            if (diffDisplay) {
                if (diff === 0) {
                    diffDisplay.textContent = '0 VND';
                    diffDisplay.style.color = '#787c82';
                } else if (diff > 0) {
                    diffDisplay.textContent = '+' + formatNumber(diff) + ' VND';
                    diffDisplay.style.color = '#d63638';
                } else {
                    diffDisplay.textContent = formatNumber(diff) + ' VND';
                    diffDisplay.style.color = '#00a32a';
                }
            }

            updatePreview(diff);
        }

        function updatePreview(priceDiff) {
            if (!previewDays || !previewPeriod || !previewAmount) {
                return;
            }

            var effectiveDate = effectiveDateInput ? effectiveDateInput.value : '';
            if (!effectiveDate || !contractEndDate || priceDiff === 0) {
                previewDays.textContent = '—';
                previewPeriod.textContent = '—';
                previewAmount.textContent = '—';
                return;
            }

            var start = new Date(effectiveDate);
            var end = new Date(contractEndDate);

            if (isNaN(start.getTime()) || isNaN(end.getTime()) || start >= end) {
                previewDays.textContent = '—';
                previewPeriod.textContent = '—';
                previewAmount.textContent = '—';
                return;
            }

            var msPerDay = 86400000;
            var remainingDays = Math.ceil((end - start) / msPerDay);
            var daysInMonth = 30;
            var proratedAmount = Math.round((priceDiff / daysInMonth) * remainingDays);

            previewDays.textContent = remainingDays + (remainingDays === 1 ? ' day' : ' days');
            previewPeriod.textContent = effectiveDate + ' — ' + contractEndDate;

            if (proratedAmount >= 0) {
                previewAmount.textContent = '+' + formatNumber(proratedAmount) + ' VND';
                previewAmount.style.color = '#d63638';
            } else {
                previewAmount.textContent = formatNumber(proratedAmount) + ' VND';
                previewAmount.style.color = '#00a32a';
            }
        }

        if (newRentInput) {
            newRentInput.addEventListener('input', updateDiff);
        }
        if (effectiveDateInput) {
            effectiveDateInput.addEventListener('change', function() {
                updateDiff();
            });
        }

        // Initial calculation
        updateDiff();
    }

    /**
     * Client-side validation for change-unit form.
     */
    function initFormValidation() {
        var wrapper = document.getElementById('cosiana-change-unit-form');
        if (!wrapper) {
            return;
        }

        var form = wrapper.querySelector('form');
        if (!form) {
            return;
        }

        form.addEventListener('submit', function(e) {
            var unitSelect = document.getElementById('to_unit_id');
            var rentInput = document.getElementById('new_rent');
            var dateInput = document.getElementById('effective_date');
            var l10n = (typeof cosianaL10n !== 'undefined') ? cosianaL10n : {};
            var errors = [];

            if (unitSelect && !unitSelect.value) {
                errors.push(l10n.selectUnit || 'Please select a unit.');
            }

            if (rentInput) {
                var rent = parseInt(rentInput.value, 10) || 0;
                if (rent <= 0) {
                    errors.push(l10n.enterRent || 'Please enter a valid rent amount.');
                }
            }

            if (dateInput) {
                if (!dateInput.value) {
                    errors.push(l10n.enterDate || 'Please enter an effective date.');
                } else {
                    var selected = new Date(dateInput.value);
                    var today = new Date();
                    today.setHours(0, 0, 0, 0);
                    if (selected < today) {
                        errors.push(l10n.futureDate || 'Effective date must be today or later.');
                    }
                }
            }

            if (errors.length > 0) {
                e.preventDefault();
                cosianaToast(errors.join('\n'), 'error');
            }
        });
    }

    // ── Quick Pay Modal ─────────────────────────────

    function initQuickPay() {
        var links = document.querySelectorAll('.cosiana-quick-pay-link');
        if (!links.length) return;

        var l10n = (typeof cosianaL10n !== 'undefined') ? cosianaL10n : {};

        links.forEach(function(link) {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                var invoiceId = link.dataset.invoiceId;
                var invoiceNo = link.dataset.invoiceNo;
                openQuickPayModal(invoiceId, invoiceNo, l10n);
            });
        });
    }

    function openQuickPayModal(invoiceId, invoiceNo, l10n) {
        // Fetch invoice info first
        var url = l10n.ajaxUrl + '?action=cosiana_invoice_info&invoice_id=' + invoiceId + '&_nonce=' + encodeURIComponent(l10n.quickPayNonce || '');

        fetch(url, { credentials: 'same-origin' })
            .then(function(res) { return res.json(); })
            .then(function(json) {
                if (!json.success) {
                    cosianaToast(json.data && json.data.message ? json.data.message : (l10n.errorGeneric || 'Error'), 'error');
                    return;
                }
                renderQuickPayModal(invoiceId, invoiceNo, json.data, l10n);
            })
            .catch(function() {
                cosianaToast(l10n.failedLoadInvoice || 'Failed to load invoice info.', 'error');
            });
    }

    function renderQuickPayModal(invoiceId, invoiceNo, info, l10n) {
        var overlay = document.createElement('div');
        overlay.className = 'cosiana-confirm-overlay';

        var fmtMoney = function(n) { return Number(n).toLocaleString('vi-VN') + ' VND'; };

        var modal = document.createElement('div');
        modal.className = 'cosiana-confirm-modal cosiana-quick-pay-modal';
        modal.innerHTML =
            '<div class="cosiana-confirm__title">' + escHtmlGlobal(l10n.quickPayTitle || 'Quick Pay') + ' — ' + escHtmlGlobal(invoiceNo) + '</div>' +
            '<div class="cosiana-quick-pay__info">' +
                '<table class="cosiana-quick-pay__table">' +
                    '<tr><td>' + escHtmlGlobal(l10n.quickPayTotal || 'Total Amount') + '</td><td class="cosiana-text-right">' + escHtmlGlobal(fmtMoney(info.total_amount)) + '</td></tr>' +
                    '<tr><td>' + escHtmlGlobal(l10n.quickPayPaid || 'Paid') + '</td><td class="cosiana-text-right">' + escHtmlGlobal(fmtMoney(info.paid_amount)) + '</td></tr>' +
                    (info.deposit_applied > 0 ? '<tr><td>' + escHtmlGlobal(l10n.quickPayDeposit || 'Deposit Applied') + '</td><td class="cosiana-text-right">' + escHtmlGlobal(fmtMoney(info.deposit_applied)) + '</td></tr>' : '') +
                    '<tr class="cosiana-quick-pay__remaining"><td><strong>' + escHtmlGlobal(l10n.quickPayRemaining || 'Remaining') + '</strong></td><td class="cosiana-text-right"><strong>' + escHtmlGlobal(fmtMoney(info.remaining)) + '</strong></td></tr>' +
                '</table>' +
            '</div>' +
            '<div class="cosiana-quick-pay__form">' +
                '<div class="cosiana-quick-pay__field">' +
                    '<label>' + escHtmlGlobal(l10n.quickPayAmount || 'Payment Amount') + '</label>' +
                    '<input type="number" class="cosiana-quick-pay__amount" value="' + info.remaining + '" min="1" max="' + info.remaining + '" step="1">' +
                '</div>' +
                '<div class="cosiana-quick-pay__field">' +
                    '<label>' + escHtmlGlobal(l10n.quickPayMethod || 'Payment Method') + '</label>' +
                    '<select class="cosiana-quick-pay__method">' +
                        '<option value="cash">' + escHtmlGlobal(l10n.methodCash || 'Cash') + '</option>' +
                        '<option value="bank_transfer">' + escHtmlGlobal(l10n.methodBank || 'Bank Transfer') + '</option>' +
                    '</select>' +
                '</div>' +
            '</div>' +
            '<div class="cosiana-confirm__actions">' +
                '<button type="button" class="cosiana-btn cosiana-btn--ghost cosiana-confirm__cancel">' + escHtmlGlobal(l10n.cancelText || 'Cancel') + '</button>' +
                '<button type="button" class="cosiana-btn cosiana-btn--primary cosiana-quick-pay__submit">' + escHtmlGlobal(l10n.quickPayConfirm || 'Confirm Payment') + '</button>' +
            '</div>';

        overlay.appendChild(modal);
        document.body.appendChild(overlay);

        requestAnimationFrame(function() {
            overlay.classList.add('cosiana-confirm-overlay--open');
        });

        var focusedBefore = document.activeElement;

        function close() {
            overlay.classList.remove('cosiana-confirm-overlay--open');
            setTimeout(function() {
                if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
                if (focusedBefore && focusedBefore.focus) focusedBefore.focus();
            }, 200);
            document.removeEventListener('keydown', onKey);
        }

        function onKey(e) {
            if (e.key === 'Escape') close();
        }

        document.addEventListener('keydown', onKey);
        overlay.addEventListener('click', function(e) {
            if (e.target === overlay) close();
        });
        modal.querySelector('.cosiana-confirm__cancel').addEventListener('click', close);

        var submitBtn = modal.querySelector('.cosiana-quick-pay__submit');
        var amountInput = modal.querySelector('.cosiana-quick-pay__amount');
        var methodSelect = modal.querySelector('.cosiana-quick-pay__method');

        submitBtn.addEventListener('click', function() {
            var amount = parseInt(amountInput.value, 10) || 0;
            var method = methodSelect.value;

            if (amount <= 0 || amount > info.remaining) {
                cosianaToast(l10n.invalidAmount || 'Invalid amount.', 'error');
                return;
            }

            submitBtn.disabled = true;
            submitBtn.textContent = l10n.processing || 'Processing...';

            var formData = new FormData();
            formData.append('action', 'cosiana_quick_pay');
            formData.append('_nonce', l10n.quickPayNonce || '');
            formData.append('invoice_id', invoiceId);
            formData.append('amount', amount);
            formData.append('method', method);

            fetch(l10n.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
            })
            .then(function(res) { return res.json(); })
            .then(function(json) {
                if (json.success) {
                    close();
                    cosianaToast(json.data.message || l10n.quickPaySuccess || 'Payment recorded.', 'success');
                    // Reload page to reflect updated status
                    setTimeout(function() { window.location.reload(); }, 800);
                } else {
                    submitBtn.disabled = false;
                    submitBtn.textContent = l10n.quickPayConfirm || 'Confirm Payment';
                    cosianaToast(json.data && json.data.message ? json.data.message : (l10n.errorGeneric || 'Error'), 'error');
                }
            })
            .catch(function() {
                submitBtn.disabled = false;
                submitBtn.textContent = l10n.quickPayConfirm || 'Confirm Payment';
                cosianaToast(l10n.networkError || 'Network error.', 'error');
            });
        });

        amountInput.focus();
        amountInput.select();
    }

    // ── Refund Modal ──

    function initRefund() {
        var links = document.querySelectorAll('.cosiana-refund-link');
        if (!links.length) return;

        var l10n = (typeof cosianaL10n !== 'undefined') ? cosianaL10n : {};

        links.forEach(function(link) {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                var contractId = link.dataset.contractId;
                var contractNo = link.dataset.contractNo;
                var refundable = parseInt(link.dataset.refundable, 10) || 0;
                var vnpayPayments = [];
                try {
                    vnpayPayments = JSON.parse(link.dataset.vnpayPayments || '[]');
                } catch (_) { /* ignore */ }
                renderRefundModal(contractId, contractNo, refundable, vnpayPayments, l10n);
            });
        });
    }

    function renderRefundModal(contractId, contractNo, refundable, vnpayPayments, l10n) {
        var overlay = document.createElement('div');
        overlay.className = 'cosiana-confirm-overlay';

        var fmtMoney = function(n) { return Number(n).toLocaleString('vi-VN') + ' VND'; };

        // Build method options
        var methodOptions =
            '<option value="cash">' + escHtmlGlobal(l10n.methodCash || 'Cash') + '</option>' +
            '<option value="bank_transfer">' + escHtmlGlobal(l10n.methodBank || 'Bank Transfer') + '</option>';

        if (vnpayPayments.length > 0) {
            methodOptions += '<option value="vnpay">' + escHtmlGlobal(l10n.methodVnpay || 'VNPay (auto refund)') + '</option>';
        }

        // Build VNPay payment selector
        var paymentSelectorHtml = '';
        if (vnpayPayments.length > 0) {
            paymentSelectorHtml =
                '<div class="cosiana-quick-pay__field cosiana-refund__vnpay-section" style="display:none">' +
                    '<label>' + escHtmlGlobal(l10n.selectPayment || 'Select Payment') + '</label>' +
                    '<select class="cosiana-refund__payment">' +
                        '<option value="">— ' + escHtmlGlobal(l10n.choosePayment || 'Choose a payment') + ' —</option>';

            vnpayPayments.forEach(function(p) {
                paymentSelectorHtml +=
                    '<option value="' + escHtmlGlobal(String(p.id)) + '" data-refundable="' + escHtmlGlobal(String(p.refundable_amount)) + '">'
                    + escHtmlGlobal(p.invoice_no || '#' + p.invoice_id)
                    + ' — ' + fmtMoney(p.amount)
                    + ' (max refund: ' + fmtMoney(p.refundable_amount) + ')'
                    + '</option>';
            });

            paymentSelectorHtml += '</select></div>';
        }

        var modal = document.createElement('div');
        modal.className = 'cosiana-confirm-modal cosiana-quick-pay-modal';
        modal.innerHTML =
            '<div class="cosiana-confirm__title">' + escHtmlGlobal(l10n.refundTitle || 'Refund Credit') + ' — ' + escHtmlGlobal(contractNo) + '</div>' +
            '<div class="cosiana-quick-pay__info">' +
                '<table class="cosiana-quick-pay__table">' +
                    '<tr class="cosiana-quick-pay__remaining"><td><strong>' + escHtmlGlobal(l10n.refundAvailable || 'Available Credit') + '</strong></td><td class="cosiana-text-right"><strong>' + escHtmlGlobal(fmtMoney(refundable)) + '</strong></td></tr>' +
                '</table>' +
            '</div>' +
            '<div class="cosiana-quick-pay__form">' +
                '<div class="cosiana-quick-pay__field">' +
                    '<label>' + escHtmlGlobal(l10n.refundMethod || 'Refund Method') + '</label>' +
                    '<select class="cosiana-refund__method">' + methodOptions + '</select>' +
                '</div>' +
                paymentSelectorHtml +
                '<div class="cosiana-quick-pay__field">' +
                    '<label>' + escHtmlGlobal(l10n.refundAmount || 'Refund Amount') + '</label>' +
                    '<input type="number" class="cosiana-refund__amount" value="' + refundable + '" min="1" max="' + refundable + '" step="1">' +
                '</div>' +
                '<div class="cosiana-quick-pay__field">' +
                    '<label>' + escHtmlGlobal(l10n.refundReason || 'Reason') + ' <small style="color:#9ca3af">(' + escHtmlGlobal(l10n.optional || 'optional') + ')</small></label>' +
                    '<textarea class="cosiana-refund__reason" rows="2" style="width:100%;resize:vertical"></textarea>' +
                '</div>' +
            '</div>' +
            '<div class="cosiana-confirm__actions">' +
                '<button type="button" class="cosiana-btn cosiana-btn--ghost cosiana-confirm__cancel">' + escHtmlGlobal(l10n.cancelText || 'Cancel') + '</button>' +
                '<button type="button" class="cosiana-btn cosiana-btn--primary cosiana-refund__submit">' + escHtmlGlobal(l10n.refundConfirm || 'Confirm Refund') + '</button>' +
            '</div>';

        overlay.appendChild(modal);
        document.body.appendChild(overlay);

        requestAnimationFrame(function() {
            overlay.classList.add('cosiana-confirm-overlay--open');
        });

        var focusedBefore = document.activeElement;
        var amountInput = modal.querySelector('.cosiana-refund__amount');
        var methodSelect = modal.querySelector('.cosiana-refund__method');
        var paymentSelect = modal.querySelector('.cosiana-refund__payment');
        var vnpaySection = modal.querySelector('.cosiana-refund__vnpay-section');
        var reasonInput = modal.querySelector('.cosiana-refund__reason');
        var submitBtn = modal.querySelector('.cosiana-refund__submit');

        // Toggle VNPay payment selector based on method
        methodSelect.addEventListener('change', function() {
            if (methodSelect.value === 'vnpay' && vnpaySection) {
                vnpaySection.style.display = '';
                // Reset amount when switching to vnpay
                if (paymentSelect && paymentSelect.value) {
                    var opt = paymentSelect.selectedOptions[0];
                    var maxRef = parseInt(opt.dataset.refundable, 10) || 0;
                    amountInput.value = maxRef;
                    amountInput.max = maxRef;
                } else {
                    amountInput.value = '';
                    amountInput.max = 0;
                }
            } else {
                if (vnpaySection) vnpaySection.style.display = 'none';
                amountInput.value = refundable;
                amountInput.max = refundable;
            }
        });

        // Update amount max when VNPay payment is selected
        if (paymentSelect) {
            paymentSelect.addEventListener('change', function() {
                if (methodSelect.value !== 'vnpay') return;
                var opt = paymentSelect.selectedOptions[0];
                var maxRef = parseInt(opt.dataset.refundable, 10) || 0;
                amountInput.value = maxRef;
                amountInput.max = maxRef;
            });
        }

        function close() {
            overlay.classList.remove('cosiana-confirm-overlay--open');
            setTimeout(function() {
                if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
                if (focusedBefore && focusedBefore.focus) focusedBefore.focus();
            }, 200);
            document.removeEventListener('keydown', onKey);
        }

        function onKey(e) {
            if (e.key === 'Escape') close();
        }

        document.addEventListener('keydown', onKey);
        overlay.addEventListener('click', function(e) {
            if (e.target === overlay) close();
        });
        modal.querySelector('.cosiana-confirm__cancel').addEventListener('click', close);

        submitBtn.addEventListener('click', function() {
            var amount = parseInt(amountInput.value, 10) || 0;
            var method = methodSelect.value;
            var maxAmount = parseInt(amountInput.max, 10) || refundable;

            if (amount <= 0 || amount > maxAmount) {
                cosianaToast(l10n.invalidAmount || 'Invalid amount.', 'error');
                return;
            }

            // VNPay: require payment selection
            if (method === 'vnpay' && paymentSelect && !paymentSelect.value) {
                cosianaToast(l10n.selectPaymentRequired || 'Please select a payment to refund.', 'error');
                return;
            }

            submitBtn.disabled = true;
            submitBtn.textContent = l10n.processing || 'Processing...';

            var formData = new FormData();
            formData.append('action', 'cosiana_refund');
            formData.append('_nonce', l10n.refundNonce || '');
            formData.append('contract_id', contractId);
            formData.append('amount', amount);
            formData.append('method', method);

            if (method === 'vnpay' && paymentSelect && paymentSelect.value) {
                formData.append('payment_id', paymentSelect.value);
            }

            var reason = reasonInput ? reasonInput.value.trim() : '';
            if (reason) {
                formData.append('reason', reason);
            }

            fetch(l10n.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
            })
            .then(function(res) { return res.json(); })
            .then(function(json) {
                if (json.success) {
                    close();
                    var msg = json.data.message || l10n.refundSuccess || 'Refund processed.';
                    if (json.data.vnpay_status === 'processing') {
                        msg += ' ' + (l10n.vnpayProcessing || '(VNPay is processing the refund)');
                    }
                    cosianaToast(msg, 'success');
                    setTimeout(function() { window.location.reload(); }, 800);
                } else {
                    submitBtn.disabled = false;
                    submitBtn.textContent = l10n.refundConfirm || 'Confirm Refund';
                    cosianaToast(json.data && json.data.message ? json.data.message : (l10n.errorGeneric || 'Error'), 'error');
                }
            })
            .catch(function() {
                submitBtn.disabled = false;
                submitBtn.textContent = l10n.refundConfirm || 'Confirm Refund';
                cosianaToast(l10n.networkError || 'Network error.', 'error');
            });
        });

        amountInput.focus();
        amountInput.select();
    }

    // ── Contract Duration Calculator ────────────────────────

    function initContractDuration() {
        var badge = document.getElementById('cosiana-contract-duration');
        if (!badge) return;

        var l10n = (typeof cosianaL10n !== 'undefined') ? cosianaL10n : {};
        var startInput = document.getElementById('start_date');
        var endInput = document.getElementById('end_date');
        if (!endInput) return;

        function getStartDate() {
            if (startInput) return startInput.value;
            return badge.dataset.startDate || '';
        }

        function calculateDuration() {
            var startStr = getStartDate();
            var endStr = endInput.value;
            if (!startStr || !endStr) {
                badge.textContent = '---';
                return;
            }

            var start = new Date(startStr);
            var end = new Date(endStr);
            if (isNaN(start.getTime()) || isNaN(end.getTime()) || end <= start) {
                badge.textContent = '---';
                return;
            }

            var months = 0;
            var cursor = new Date(start);
            while (true) {
                var next = new Date(cursor);
                next.setMonth(next.getMonth() + 1);
                if (next > end) break;
                months++;
                cursor = next;
            }

            var diffTime = end.getTime() - cursor.getTime();
            var days = Math.round(diffTime / (1000 * 60 * 60 * 24));

            var parts = [];
            if (months > 0) parts.push(months + ' ' + (l10n.months || 'tháng'));
            if (days > 0) parts.push(days + ' ' + (l10n.days || 'ngày'));
            badge.textContent = parts.length > 0 ? parts.join(' ') : '---';
        }

        if (startInput) startInput.addEventListener('change', calculateDuration);
        endInput.addEventListener('change', calculateDuration);
        calculateDuration();
    }

    // ── Create Invoice Modal ─────────────────────────────

    function initCreateInvoice() {
        var links = document.querySelectorAll('.cosiana-create-invoice-link');
        if (!links.length) return;

        var l10n = (typeof cosianaL10n !== 'undefined') ? cosianaL10n : {};

        links.forEach(function(link) {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                renderCreateInvoiceModal({
                    contractId: link.dataset.contractId,
                    rentAmount: link.dataset.rentAmount || '0',
                    startDate: link.dataset.startDate || '',
                    endDate: link.dataset.endDate || '',
                }, l10n);
            });
        });
    }

    function renderCreateInvoiceModal(opts, l10n) {
        var contractId = opts.contractId;
        var rentAmount = opts.rentAmount;
        var contractStart = opts.startDate;
        var contractEnd = opts.endDate;

        var overlay = document.createElement('div');
        overlay.className = 'cosiana-confirm-overlay';

        // Default dates: period_start = 1st of current month, period_end = last of current month
        var now = new Date();
        var year = now.getFullYear();
        var month = now.getMonth();
        var firstDay = new Date(year, month, 1);
        var lastDay = new Date(year, month + 1, 0);

        function pad(n) { return n < 10 ? '0' + n : '' + n; }
        function fmtDate(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }

        var defaultStart = fmtDate(firstDay);
        var defaultEnd = fmtDate(lastDay);
        var defaultDue = fmtDate(lastDay);

        // Clamp defaults to contract range
        if (contractStart && defaultStart < contractStart) defaultStart = contractStart;
        if (contractEnd && defaultEnd > contractEnd) defaultEnd = contractEnd;
        if (contractEnd && defaultDue > contractEnd) defaultDue = contractEnd;

        var minAttr = contractStart ? ' min="' + escHtmlGlobal(contractStart) + '"' : '';
        var maxAttr = contractEnd ? ' max="' + escHtmlGlobal(contractEnd) + '"' : '';

        var modal = document.createElement('div');
        modal.className = 'cosiana-confirm-modal cosiana-quick-pay-modal cosiana-create-invoice-modal';
        modal.innerHTML =
            '<div class="cosiana-confirm__title">' + escHtmlGlobal(l10n.createInvoiceTitle || 'Create Invoice') + '</div>' +
            '<div class="cosiana-quick-pay__form">' +
                '<div class="cosiana-quick-pay__field">' +
                    '<label>' + escHtmlGlobal(l10n.invoiceType || 'Invoice Type') + '</label>' +
                    '<select class="cosiana-ci__type">' +
                        '<option value="rent">' + escHtmlGlobal(l10n.typeRent || 'Rent') + '</option>' +
                        '<option value="adjustment">' + escHtmlGlobal(l10n.typeAdjustment || 'Adjustment') + '</option>' +
                    '</select>' +
                '</div>' +
                '<div class="cosiana-quick-pay__field-row">' +
                    '<div class="cosiana-quick-pay__field">' +
                        '<label>' + escHtmlGlobal(l10n.periodStart || 'Period Start') + '</label>' +
                        '<input type="date" class="cosiana-ci__period-start" value="' + defaultStart + '"' + minAttr + maxAttr + '>' +
                    '</div>' +
                    '<div class="cosiana-quick-pay__field">' +
                        '<label>' + escHtmlGlobal(l10n.periodEnd || 'Period End') + '</label>' +
                        '<input type="date" class="cosiana-ci__period-end" value="' + defaultEnd + '"' + minAttr + maxAttr + '>' +
                    '</div>' +
                '</div>' +
                '<div class="cosiana-quick-pay__field">' +
                    '<label>' + escHtmlGlobal(l10n.totalAmount || 'Total Amount (VND)') + '</label>' +
                    '<input type="number" class="cosiana-ci__amount" value="' + escHtmlGlobal(rentAmount) + '" min="1" step="1">' +
                '</div>' +
                '<div class="cosiana-quick-pay__field">' +
                    '<label>' + escHtmlGlobal(l10n.invoiceDueDate || 'Due Date') + '</label>' +
                    '<input type="date" class="cosiana-ci__due-date" value="' + defaultDue + '"' + minAttr + '>' +
                '</div>' +
            '</div>' +
            '<div class="cosiana-confirm__actions">' +
                '<button type="button" class="cosiana-btn cosiana-btn--ghost cosiana-confirm__cancel">' + escHtmlGlobal(l10n.cancelText || 'Cancel') + '</button>' +
                '<button type="button" class="cosiana-btn cosiana-btn--primary cosiana-ci__submit">' + escHtmlGlobal(l10n.createInvoiceConfirm || 'Create Invoice') + '</button>' +
            '</div>';

        overlay.appendChild(modal);
        document.body.appendChild(overlay);

        requestAnimationFrame(function() {
            overlay.classList.add('cosiana-confirm-overlay--open');
        });

        var focusedBefore = document.activeElement;

        function close() {
            overlay.classList.remove('cosiana-confirm-overlay--open');
            setTimeout(function() {
                if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
                if (focusedBefore && focusedBefore.focus) focusedBefore.focus();
            }, 200);
            document.removeEventListener('keydown', onKey);
        }

        function onKey(e) {
            if (e.key === 'Escape') close();
        }

        document.addEventListener('keydown', onKey);
        overlay.addEventListener('click', function(e) {
            if (e.target === overlay) close();
        });
        modal.querySelector('.cosiana-confirm__cancel').addEventListener('click', close);

        var submitBtn = modal.querySelector('.cosiana-ci__submit');
        var typeSelect = modal.querySelector('.cosiana-ci__type');
        var periodStartInput = modal.querySelector('.cosiana-ci__period-start');
        var periodEndInput = modal.querySelector('.cosiana-ci__period-end');
        var amountInput = modal.querySelector('.cosiana-ci__amount');
        var dueDateInput = modal.querySelector('.cosiana-ci__due-date');

        submitBtn.addEventListener('click', function() {
            var type = typeSelect.value;
            var periodStart = periodStartInput.value;
            var periodEnd = periodEndInput.value;
            var amount = parseInt(amountInput.value, 10) || 0;
            var dueDate = dueDateInput.value;

            // Client-side validation
            if (!periodStart || !periodEnd) {
                cosianaToast(l10n.vPeriod || 'Please enter the billing period.', 'error');
                return;
            }
            if (amount <= 0) {
                cosianaToast(l10n.vAmount || 'Please enter a valid amount.', 'error');
                return;
            }
            if (!dueDate) {
                cosianaToast(l10n.vDueDate || 'Please enter a due date.', 'error');
                return;
            }

            submitBtn.disabled = true;
            submitBtn.textContent = l10n.processing || 'Processing...';

            var formData = new FormData();
            formData.append('action', 'cosiana_create_invoice');
            formData.append('_nonce', l10n.invoiceFormNonce || '');
            formData.append('contract_id', contractId);
            formData.append('type', type);
            formData.append('period_start', periodStart);
            formData.append('period_end', periodEnd);
            formData.append('total_amount', amount);
            formData.append('due_date', dueDate);

            fetch(l10n.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
            })
            .then(function(res) { return res.json(); })
            .then(function(json) {
                if (json.success) {
                    close();
                    cosianaToast(json.data.message || l10n.createInvoiceSuccess || 'Invoice created.', 'success');
                    setTimeout(function() { window.location.reload(); }, 800);
                } else {
                    submitBtn.disabled = false;
                    submitBtn.textContent = l10n.createInvoiceConfirm || 'Create Invoice';
                    cosianaToast(json.data && json.data.message ? json.data.message : (l10n.errorGeneric || 'Error'), 'error');
                }
            })
            .catch(function() {
                submitBtn.disabled = false;
                submitBtn.textContent = l10n.createInvoiceConfirm || 'Create Invoice';
                cosianaToast(l10n.networkError || 'Network error.', 'error');
            });
        });

        amountInput.focus();
        amountInput.select();
    }

    /**
     * Change Unit modal (inline on contract edit page).
     */
    function initChangeUnitModal() {
        var links = document.querySelectorAll('.cosiana-change-unit-link');
        if (!links.length) return;

        var l10n = (typeof cosianaL10n !== 'undefined') ? cosianaL10n : {};

        links.forEach(function(link) {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                renderChangeUnitModal({
                    contractId:      link.dataset.contractId,
                    currentRent:     parseInt(link.dataset.currentRent, 10) || 0,
                    contractEndDate: link.dataset.contractEndDate || '',
                    currentUnit:     link.dataset.currentUnit || '',
                }, l10n);
            });
        });
    }

    function renderChangeUnitModal(opts, l10n) {
        var focusedBefore = document.activeElement;

        var overlay = document.createElement('div');
        overlay.className = 'cosiana-confirm-overlay';

        var today = new Date();
        function pad(n) { return n < 10 ? '0' + n : '' + n; }
        function fmtDate(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
        function formatNumber(n) { return n.toLocaleString('vi-VN'); }

        var defaultDate = fmtDate(today);

        var modal = document.createElement('div');
        modal.className = 'cosiana-confirm-modal cosiana-quick-pay-modal cosiana-change-unit-modal';
        modal.innerHTML =
            '<div class="cosiana-confirm__title">' + escHtmlGlobal(l10n.changeUnitTitle || 'Change Unit') + '</div>' +
            '<div class="cosiana-quick-pay__info">' +
                '<span>' + escHtmlGlobal(l10n.currentUnit || 'Current unit') + ':</span> ' +
                '<strong>' + escHtmlGlobal(opts.currentUnit) + '</strong>' +
                ' &mdash; ' +
                '<span>' + escHtmlGlobal(l10n.currentRent || 'Current rent') + ':</span> ' +
                '<strong>' + formatNumber(opts.currentRent) + ' VND</strong>' +
            '</div>' +
            '<div class="cosiana-quick-pay__form">' +
                '<div class="cosiana-quick-pay__field">' +
                    '<label>' + escHtmlGlobal(l10n.newUnit || 'New Unit') + '</label>' +
                    '<select class="cosiana-cu__unit-select" disabled>' +
                        '<option value="">' + escHtmlGlobal(l10n.loadingUnits || 'Loading…') + '</option>' +
                    '</select>' +
                '</div>' +
                '<div class="cosiana-quick-pay__field-row">' +
                    '<div class="cosiana-quick-pay__field">' +
                        '<label>' + escHtmlGlobal(l10n.newRent || 'New Rent Amount (VND)') + '</label>' +
                        '<input type="number" class="cosiana-cu__new-rent" value="" min="1">' +
                    '</div>' +
                    '<div class="cosiana-quick-pay__field">' +
                        '<label>' + escHtmlGlobal(l10n.effectiveDate || 'Effective Date') + '</label>' +
                        '<input type="date" class="cosiana-cu__effective-date" value="' + defaultDate + '">' +
                    '</div>' +
                '</div>' +
                '<div class="cosiana-quick-pay__field">' +
                    '<label>' + escHtmlGlobal(l10n.priceDifference || 'Price Difference') + '</label>' +
                    '<div class="cosiana-cu__price-diff" style="font-weight:600;font-size:14px;">&mdash;</div>' +
                '</div>' +
                '<div class="cosiana-cu__preview-box cosiana-preview-box" style="display:none;">' +
                    '<h4 style="margin:0 0 8px;">' + escHtmlGlobal(l10n.adjustmentPreview || 'Adjustment Invoice Preview') + '</h4>' +
                    '<table class="widefat" style="margin:0;">' +
                        '<tr><th>' + escHtmlGlobal(l10n.remainingDays || 'Remaining days') + '</th><td class="cosiana-cu__preview-days">&mdash;</td></tr>' +
                        '<tr><th>' + escHtmlGlobal(l10n.periodStart || 'Period') + '</th><td class="cosiana-cu__preview-period">&mdash;</td></tr>' +
                        '<tr><th>' + escHtmlGlobal(l10n.proratedAmount || 'Prorated amount') + '</th><td class="cosiana-cu__preview-amount">&mdash;</td></tr>' +
                    '</table>' +
                '</div>' +
            '</div>' +
            '<div class="cosiana-confirm__actions">' +
                '<button class="button cosiana-confirm__cancel">' + escHtmlGlobal(l10n.cancelText || 'Cancel') + '</button>' +
                '<button class="button button-primary cosiana-cu__submit" disabled>' + escHtmlGlobal(l10n.changeUnitBtn || 'Change Unit') + '</button>' +
            '</div>';

        overlay.appendChild(modal);
        document.body.appendChild(overlay);
        requestAnimationFrame(function() { overlay.classList.add('cosiana-confirm-overlay--open'); });

        // Elements
        var unitSelect   = modal.querySelector('.cosiana-cu__unit-select');
        var newRentInput = modal.querySelector('.cosiana-cu__new-rent');
        var dateInput    = modal.querySelector('.cosiana-cu__effective-date');
        var diffDisplay  = modal.querySelector('.cosiana-cu__price-diff');
        var previewBox   = modal.querySelector('.cosiana-cu__preview-box');
        var previewDays  = modal.querySelector('.cosiana-cu__preview-days');
        var previewPeriod = modal.querySelector('.cosiana-cu__preview-period');
        var previewAmount = modal.querySelector('.cosiana-cu__preview-amount');
        var submitBtn    = modal.querySelector('.cosiana-cu__submit');

        // Close helpers
        function close() {
            overlay.classList.remove('cosiana-confirm-overlay--open');
            setTimeout(function() {
                if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
                if (focusedBefore && focusedBefore.focus) focusedBefore.focus();
            }, 200);
            document.removeEventListener('keydown', onKey);
        }

        function onKey(e) { if (e.key === 'Escape') close(); }
        document.addEventListener('keydown', onKey);
        overlay.addEventListener('click', function(e) { if (e.target === overlay) close(); });
        modal.querySelector('.cosiana-confirm__cancel').addEventListener('click', close);

        // Load available units via AJAX
        var url = (l10n.ajaxUrl || '/wp-admin/admin-ajax.php') +
            '?action=cosiana_available_units&_nonce=' + encodeURIComponent(l10n.changeUnitNonce || '') +
            '&contract_id=' + encodeURIComponent(opts.contractId);

        fetch(url, { credentials: 'same-origin' })
            .then(function(res) { return res.json(); })
            .then(function(json) {
                if (!json.success || !json.data.units.length) {
                    unitSelect.innerHTML = '<option value="">' + escHtmlGlobal(l10n.noUnitsAvailable || 'No available units.') + '</option>';
                    return;
                }

                var html = '<option value="">' + escHtmlGlobal(l10n.selectUnitPlaceholder || '— Select Unit —') + '</option>';
                json.data.units.forEach(function(u) {
                    html += '<option value="' + u.id + '" data-base-price="' + u.base_price + '">' + escHtmlGlobal(u.label) + '</option>';
                });
                unitSelect.innerHTML = html;
                unitSelect.disabled = false;
                submitBtn.disabled = false;
            })
            .catch(function() {
                unitSelect.innerHTML = '<option value="">' + escHtmlGlobal(l10n.errorLoadingUnits || 'Error loading units.') + '</option>';
            });

        // When unit selected, auto-fill base_price into new_rent
        unitSelect.addEventListener('change', function() {
            var opt = unitSelect.options[unitSelect.selectedIndex];
            var basePrice = opt ? opt.dataset.basePrice : '';
            if (basePrice) {
                newRentInput.value = basePrice;
            }
            updateCalculator();
        });

        newRentInput.addEventListener('input', updateCalculator);
        dateInput.addEventListener('change', updateCalculator);

        // Calculator: price diff + prorated preview
        function updateCalculator() {
            var newRent = parseInt(newRentInput.value, 10) || 0;
            var diff = newRent - opts.currentRent;

            // Price diff display
            if (diff === 0 || !newRent) {
                diffDisplay.textContent = newRent ? '0 VND' : '—';
                diffDisplay.style.color = '#787c82';
            } else if (diff > 0) {
                diffDisplay.textContent = '+' + formatNumber(diff) + ' VND';
                diffDisplay.style.color = '#d63638';
            } else {
                diffDisplay.textContent = formatNumber(diff) + ' VND';
                diffDisplay.style.color = '#00a32a';
            }

            // Prorated preview
            var effectiveDate = dateInput.value;
            if (!effectiveDate || !opts.contractEndDate || diff === 0) {
                previewBox.style.display = 'none';
                return;
            }

            var start = new Date(effectiveDate);
            var end = new Date(opts.contractEndDate);

            // Period end = min(end-of-month, contract end)
            var endOfMonth = new Date(start.getFullYear(), start.getMonth() + 1, 0);
            var periodEnd = endOfMonth < end ? endOfMonth : end;

            if (isNaN(start.getTime()) || isNaN(periodEnd.getTime()) || start >= periodEnd) {
                previewBox.style.display = 'none';
                return;
            }

            var msPerDay = 86400000;
            var remainingDays = Math.round((periodEnd - start) / msPerDay) + 1;
            var proratedAmount = Math.round(Math.abs(diff) * remainingDays / 30);

            previewBox.style.display = 'block';
            previewDays.textContent = remainingDays + (remainingDays === 1 ? ' day' : ' days');
            previewPeriod.textContent = effectiveDate + ' — ' + fmtDate(periodEnd);

            if (diff > 0) {
                previewAmount.textContent = '+' + formatNumber(proratedAmount) + ' VND';
                previewAmount.style.color = '#d63638';
            } else {
                previewAmount.textContent = '-' + formatNumber(proratedAmount) + ' VND';
                previewAmount.style.color = '#00a32a';
            }
        }

        // Submit
        submitBtn.addEventListener('click', function() {
            var toUnitId = unitSelect.value;
            var newRent = parseInt(newRentInput.value, 10) || 0;
            var effectiveDate = dateInput.value;

            if (!toUnitId) {
                cosianaToast(l10n.selectUnit || 'Please select a unit.', 'error');
                return;
            }
            if (newRent <= 0) {
                cosianaToast(l10n.vRent || 'Please enter a valid rent amount.', 'error');
                return;
            }
            if (!effectiveDate) {
                cosianaToast(l10n.vEffectiveDate || 'Please enter an effective date.', 'error');
                return;
            }

            submitBtn.disabled = true;
            submitBtn.textContent = l10n.processing || 'Processing…';

            var formData = new FormData();
            formData.append('action', 'cosiana_change_unit');
            formData.append('_nonce', l10n.changeUnitNonce || '');
            formData.append('contract_id', opts.contractId);
            formData.append('to_unit_id', toUnitId);
            formData.append('new_rent', newRent);
            formData.append('effective_date', effectiveDate);

            fetch(l10n.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
            })
            .then(function(res) { return res.json(); })
            .then(function(json) {
                if (json.success) {
                    close();
                    cosianaToast(json.data.message || l10n.changeUnitSuccess || 'Unit changed.', 'success');
                    setTimeout(function() { window.location.reload(); }, 800);
                } else {
                    submitBtn.disabled = false;
                    submitBtn.textContent = l10n.changeUnitBtn || 'Change Unit';
                    cosianaToast(json.data && json.data.message ? json.data.message : (l10n.errorGeneric || 'Error'), 'error');
                }
            })
            .catch(function() {
                submitBtn.disabled = false;
                submitBtn.textContent = l10n.changeUnitBtn || 'Change Unit';
                cosianaToast(l10n.networkError || 'Network error.', 'error');
            });
        });
    }

})();
