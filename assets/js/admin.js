/* Cosiana Rental ERP Admin Scripts */
(function() {
    'use strict';

    // ── Toast Notification ────────────────────────

    var toastContainer = null;

    function cosianaToast(message, type) {
        type = type || 'error';
        if (!toastContainer) {
            toastContainer = document.createElement('div');
            toastContainer.className = 'cosiana-toast-container';
            document.body.appendChild(toastContainer);
        }

        var toast = document.createElement('div');
        toast.className = 'cosiana-toast cosiana-toast--' + type;

        var icon = type === 'success' ? 'yes-alt' : 'warning';
        toast.innerHTML =
            '<span class="dashicons dashicons-' + icon + ' cosiana-toast__icon"></span>' +
            '<span class="cosiana-toast__msg">' + escHtmlGlobal(message) + '</span>' +
            '<button type="button" class="cosiana-toast__close">&times;</button>';

        toast.querySelector('.cosiana-toast__close').addEventListener('click', function() {
            dismissToast(toast);
        });

        toastContainer.appendChild(toast);
        requestAnimationFrame(function() {
            toast.classList.add('cosiana-toast--visible');
        });

        setTimeout(function() { dismissToast(toast); }, 5000);
    }

    function dismissToast(toast) {
        if (!toast || !toast.parentNode) return;
        toast.classList.remove('cosiana-toast--visible');
        toast.classList.add('cosiana-toast--exit');
        setTimeout(function() {
            if (toast.parentNode) toast.parentNode.removeChild(toast);
        }, 300);
    }

    // ── Confirm Modal ─────────────────────────────

    function cosianaConfirm(opts) {
        var title = opts.title || '';
        var message = opts.message || '';
        var confirmText = opts.confirmText || 'OK';
        var cancelText = opts.cancelText || 'Cancel';
        var confirmClass = opts.confirmClass || 'cosiana-btn--primary';
        var onConfirm = opts.onConfirm || function() {};

        var overlay = document.createElement('div');
        overlay.className = 'cosiana-confirm-overlay';

        var modal = document.createElement('div');
        modal.className = 'cosiana-confirm-modal';
        modal.innerHTML =
            (title ? '<div class="cosiana-confirm__title">' + escHtmlGlobal(title) + '</div>' : '') +
            '<div class="cosiana-confirm__message">' + escHtmlGlobal(message) + '</div>' +
            '<div class="cosiana-confirm__actions">' +
                '<button type="button" class="cosiana-btn cosiana-btn--ghost cosiana-confirm__cancel">' + escHtmlGlobal(cancelText) + '</button>' +
                '<button type="button" class="cosiana-btn ' + confirmClass + ' cosiana-confirm__ok">' + escHtmlGlobal(confirmText) + '</button>' +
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
            if (e.key === 'Escape') { close(); }
        }

        document.addEventListener('keydown', onKey);
        overlay.addEventListener('click', function(e) {
            if (e.target === overlay) close();
        });
        modal.querySelector('.cosiana-confirm__cancel').addEventListener('click', close);
        modal.querySelector('.cosiana-confirm__ok').addEventListener('click', function() {
            close();
            onConfirm();
        });

        modal.querySelector('.cosiana-confirm__ok').focus();
    }

    // Global escHtml helper (used by toast/confirm before DOMContentLoaded)
    function escHtmlGlobal(s) {
        var d = document.createElement('div');
        d.appendChild(document.createTextNode(s || ''));
        return d.innerHTML;
    }

    document.addEventListener('DOMContentLoaded', function() {
        initDeleteConfirm();
        initTerminateConfirm();
        initChangeUnitCalculator();
        initFormValidation();
        initBookingCalendar();
        initQuickPay();
        initRefund();
        initContractDuration();
    });

    /**
     * Delete confirmation for delete links.
     */
    function initDeleteConfirm() {
        document.querySelectorAll('.cosiana-delete-link, a[href*="action=delete"]').forEach(function(link) {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                var href = link.href;
                var msg = (typeof cosianaL10n !== 'undefined' && cosianaL10n.confirmDelete)
                    ? cosianaL10n.confirmDelete
                    : 'Are you sure you want to delete this item? This action cannot be undone.';
                cosianaConfirm({
                    title: 'Confirm Delete',
                    message: msg,
                    confirmText: 'Delete',
                    confirmClass: 'cosiana-btn--danger',
                    onConfirm: function() { window.location.href = href; }
                });
            });
        });
    }

    /**
     * Terminate contract confirmation.
     */
    function initTerminateConfirm() {
        document.querySelectorAll('a[href*="action=terminate"]').forEach(function(link) {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                var href = link.href;
                var msg = (typeof cosianaL10n !== 'undefined' && cosianaL10n.confirmTerminate)
                    ? cosianaL10n.confirmTerminate
                    : 'Are you sure you want to terminate this contract?';
                cosianaConfirm({
                    title: 'Confirm Terminate',
                    message: msg,
                    confirmText: 'Terminate',
                    confirmClass: 'cosiana-btn--danger',
                    onConfirm: function() { window.location.href = href; }
                });
            });
        });
    }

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

    /**
     * Booking Calendar module — modern UI with view modes.
     */
    function initBookingCalendar() {
        var container = document.getElementById('cosiana-calendar-container');
        if (!container) return;

        var l10n = (typeof cosianaL10n !== 'undefined') ? cosianaL10n : {};
        var propertyId = parseInt(container.dataset.propertyId, 10) || 0;
        var now = new Date();
        var currentYear = now.getFullYear();
        var currentMonth = now.getMonth() + 1;

        // View mode: 1, 2, 3, or 'custom'
        var viewMode = 1;
        var customStart = '';
        var customEnd = '';

        var calendarData = null;
        var selectState = { unitId: null, startDay: null, endDay: null, selecting: false };

        // View mode buttons
        var viewBtns = document.querySelectorAll('.cosiana-view-btn');
        var customRangeEl = document.getElementById('cosiana-custom-range');
        var rangeStartInput = document.getElementById('cosiana-range-start');
        var rangeEndInput = document.getElementById('cosiana-range-end');
        var applyRangeBtn = document.getElementById('cosiana-apply-range');

        function openPopover() { if (customRangeEl) customRangeEl.classList.add('cosiana-custom-popover--open'); }
        function closePopover() { if (customRangeEl) customRangeEl.classList.remove('cosiana-custom-popover--open'); }

        viewBtns.forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                var mode = btn.dataset.mode;
                viewBtns.forEach(function(b) { b.classList.remove('cosiana-view-btn--active'); });
                btn.classList.add('cosiana-view-btn--active');

                if (mode === 'custom') {
                    viewMode = 'custom';
                    openPopover();
                    e.stopPropagation();
                } else {
                    viewMode = parseInt(mode, 10);
                    closePopover();
                    loadCalendar();
                }
            });
        });

        // Click outside to close popover
        document.addEventListener('click', function(e) {
            if (customRangeEl && customRangeEl.classList.contains('cosiana-custom-popover--open')) {
                if (!customRangeEl.contains(e.target) && !(e.target.dataset && e.target.dataset.mode === 'custom')) {
                    closePopover();
                }
            }
        });
        // Prevent clicks inside popover from closing it
        if (customRangeEl) customRangeEl.addEventListener('click', function(e) { e.stopPropagation(); });

        if (applyRangeBtn) applyRangeBtn.addEventListener('click', function() {
            if (rangeStartInput && rangeEndInput && rangeStartInput.value && rangeEndInput.value) {
                customStart = rangeStartInput.value;
                customEnd = rangeEndInput.value;
                if (customStart > customEnd) {
                    var tmp = customStart; customStart = customEnd; customEnd = tmp;
                    rangeStartInput.value = customStart; rangeEndInput.value = customEnd;
                }
                closePopover();
                loadCalendar();
            }
        });

        // Navigation
        var prevBtn = document.getElementById('cosiana-prev-month');
        var nextBtn = document.getElementById('cosiana-next-month');
        var todayBtn = document.getElementById('cosiana-today-btn');
        var monthLabel = document.getElementById('cosiana-current-month');

        if (prevBtn) prevBtn.addEventListener('click', function() {
            if (viewMode === 'custom') return;
            var step = viewMode;
            currentMonth -= step;
            while (currentMonth < 1) { currentMonth += 12; currentYear--; }
            loadCalendar();
        });
        if (nextBtn) nextBtn.addEventListener('click', function() {
            if (viewMode === 'custom') return;
            var step = viewMode;
            currentMonth += step;
            while (currentMonth > 12) { currentMonth -= 12; currentYear++; }
            loadCalendar();
        });
        if (todayBtn) todayBtn.addEventListener('click', function() {
            currentYear = now.getFullYear(); currentMonth = now.getMonth() + 1;
            if (viewMode === 'custom') {
                // Switch back to 1-month
                viewMode = 1;
                viewBtns.forEach(function(b) { b.classList.remove('cosiana-view-btn--active'); });
                var oneBtn = document.querySelector('.cosiana-view-btn[data-mode="1"]');
                if (oneBtn) oneBtn.classList.add('cosiana-view-btn--active');
                closePopover();
            }
            loadCalendar();
        });

        // Panel
        var overlay = document.getElementById('cosiana-booking-overlay');
        var bookingPanel = document.getElementById('cosiana-booking-panel');
        var closeBtn = document.getElementById('cosiana-close-panel');
        var cancelBtn = document.getElementById('cosiana-bf-cancel');

        if (closeBtn) closeBtn.addEventListener('click', closePanel);
        if (cancelBtn) cancelBtn.addEventListener('click', closePanel);
        if (overlay) overlay.addEventListener('click', closePanel);

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && bookingPanel && bookingPanel.style.display !== 'none') closePanel();
        });

        // Tenant autocomplete + create
        var tenantSearch = document.getElementById('cosiana-bf-tenant-search');
        var tenantIdInput = document.getElementById('cosiana-bf-tenant-id');
        var tenantResults = document.getElementById('cosiana-tenant-results');
        var tenantSelected = document.getElementById('cosiana-bf-tenant-selected');
        var tenantName = document.getElementById('cosiana-bf-tenant-name');
        var tenantClear = document.getElementById('cosiana-bf-tenant-clear');
        var searchTimeout = null;

        // Tab switching: search / create
        var tenantTabs = document.querySelectorAll('.cosiana-tenant-tab');
        var tenantPaneSearch = document.getElementById('cosiana-tenant-pane-search');
        var tenantPaneCreate = document.getElementById('cosiana-tenant-pane-create');
        var createTenantBtn = document.getElementById('cosiana-bf-create-tenant');
        var newTenantNameInput = document.getElementById('cosiana-bf-new-tenant-name');
        var newTenantPhoneInput = document.getElementById('cosiana-bf-new-tenant-phone');
        var newTenantEmailInput = document.getElementById('cosiana-bf-new-tenant-email');

        tenantTabs.forEach(function(tab) {
            tab.addEventListener('click', function() {
                if (tenantSelected && tenantSelected.style.display !== 'none') return;
                var mode = tab.dataset.tab;
                tenantTabs.forEach(function(t) { t.classList.remove('cosiana-tenant-tab--active'); });
                tab.classList.add('cosiana-tenant-tab--active');
                if (tenantPaneSearch) tenantPaneSearch.classList.toggle('cosiana-tenant-pane--active', mode === 'search');
                if (tenantPaneCreate) tenantPaneCreate.classList.toggle('cosiana-tenant-pane--active', mode === 'create');
                hideTenantResults();
            });
        });

        if (tenantSearch) {
            tenantSearch.addEventListener('input', function() {
                clearTimeout(searchTimeout);
                var kw = tenantSearch.value.trim();
                if (kw.length < 2) { hideTenantResults(); return; }
                searchTimeout = setTimeout(function() { searchTenants(kw); }, 300);
            });
            tenantSearch.addEventListener('blur', function() { setTimeout(hideTenantResults, 200); });
        }

        if (tenantClear) tenantClear.addEventListener('click', clearTenantSelection);

        // Create tenant button
        if (createTenantBtn) {
            createTenantBtn.addEventListener('click', function() {
                var name = newTenantNameInput ? newTenantNameInput.value.trim() : '';
                if (!name) {
                    if (newTenantNameInput) { newTenantNameInput.focus(); newTenantNameInput.classList.add('cosiana-bf-input--error'); }
                    return;
                }
                if (newTenantNameInput) newTenantNameInput.classList.remove('cosiana-bf-input--error');

                createTenantBtn.disabled = true;
                createTenantBtn.innerHTML = '<span class="cosiana-loading-spinner cosiana-loading-spinner--sm"></span> ' + escHtml(l10n.creating || 'Creating...');

                var formData = new FormData();
                formData.append('action', 'cosiana_create_tenant');
                formData.append('nonce', l10n.calendarNonce);
                formData.append('name', name);
                formData.append('phone', newTenantPhoneInput ? newTenantPhoneInput.value.trim() : '');
                formData.append('email', newTenantEmailInput ? newTenantEmailInput.value.trim() : '');

                fetch(l10n.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: formData })
                    .then(function(r) { return r.json(); })
                    .then(function(json) {
                        createTenantBtn.disabled = false;
                        createTenantBtn.innerHTML = '<span class="dashicons dashicons-plus-alt2"></span> ' + escHtml(l10n.createTenant || 'Create Tenant');
                        if (json.success) {
                            selectTenant(json.data.id, json.data.name, json.data.phone || '', json.data.email || '');
                            resetCreateForm();
                        } else {
                            cosianaToast(json.data && json.data.message || 'Error creating tenant.', 'error');
                        }
                    })
                    .catch(function() {
                        createTenantBtn.disabled = false;
                        createTenantBtn.innerHTML = '<span class="dashicons dashicons-plus-alt2"></span> ' + escHtml(l10n.createTenant || 'Create Tenant');
                        cosianaToast('Network error. Please try again.', 'error');
                    });
            });
        }

        function resetCreateForm() {
            if (newTenantNameInput) { newTenantNameInput.value = ''; newTenantNameInput.classList.remove('cosiana-bf-input--error'); }
            if (newTenantPhoneInput) newTenantPhoneInput.value = '';
            if (newTenantEmailInput) newTenantEmailInput.value = '';
        }

        function clearTenantSelection() {
            tenantIdInput.value = '';
            if (tenantSearch) tenantSearch.value = '';
            if (tenantSelected) tenantSelected.style.display = 'none';
            // Show tabs and active pane again
            if (tenantPaneSearch) tenantPaneSearch.classList.add('cosiana-tenant-pane--active');
            if (tenantPaneCreate) tenantPaneCreate.classList.remove('cosiana-tenant-pane--active');
            tenantTabs.forEach(function(t) {
                t.classList.toggle('cosiana-tenant-tab--active', t.dataset.tab === 'search');
            });
            showTenantTabs();
        }

        function hideTenantTabs() {
            tenantTabs.forEach(function(t) { t.parentElement.style.display = 'none'; });
            if (tenantPaneSearch) tenantPaneSearch.classList.remove('cosiana-tenant-pane--active');
            if (tenantPaneCreate) tenantPaneCreate.classList.remove('cosiana-tenant-pane--active');
        }

        function showTenantTabs() {
            tenantTabs.forEach(function(t) { t.parentElement.style.display = ''; });
        }

        // Form inputs
        var rentInput = document.getElementById('cosiana-bf-rent');
        var depositInput = document.getElementById('cosiana-bf-deposit');
        var depositDeducted = document.getElementById('cosiana-bf-deposit-deducted');
        var paymentMonths = document.getElementById('cosiana-bf-payment-months');
        var startDateInput = document.getElementById('cosiana-bf-start-date');
        var endDateInput = document.getElementById('cosiana-bf-end-date');
        var depositMethodSelect = document.getElementById('cosiana-bf-deposit-method');
        var txnRefWrap = document.getElementById('cosiana-bf-txn-ref-wrap');
        var txnRefInput = document.getElementById('cosiana-bf-txn-ref');

        // Toggle transaction ref visibility based on deposit method
        if (depositMethodSelect) {
            depositMethodSelect.addEventListener('change', function() {
                if (txnRefWrap) {
                    txnRefWrap.style.display = (depositMethodSelect.value === 'bank_transfer') ? '' : 'none';
                }
                if (depositMethodSelect.value !== 'bank_transfer' && txnRefInput) {
                    txnRefInput.value = '';
                }
            });
        }

        [rentInput, depositInput, depositDeducted, paymentMonths, startDateInput, endDateInput].forEach(function(el) {
            if (el) { el.addEventListener('change', updateInvoicePreview); el.addEventListener('input', updateInvoicePreview); }
        });

        // Conflict check when dates change
        [startDateInput, endDateInput].forEach(function(el) {
            if (el) { el.addEventListener('change', checkConflicts); }
        });

        var statsBar = document.getElementById('cosiana-stats-bar');

        // Initial load
        if (propertyId > 0) {
            loadCalendar();
        } else {
            container.innerHTML = '<div class="cosiana-calendar-empty"><span class="dashicons dashicons-building"></span><p>Please select a property to view the calendar.</p></div>';
        }

        // ── Date range helpers ──────────────────────────

        function getDateRange() {
            if (viewMode === 'custom' && customStart && customEnd) {
                return { start: customStart, end: customEnd };
            }
            var startDate = new Date(currentYear, currentMonth - 1, 1);
            var endDate = new Date(currentYear, currentMonth - 1 + viewMode, 0);
            return { start: dateToStr(startDate), end: dateToStr(endDate) };
        }

        function buildDayColumns(startStr, endStr) {
            var cols = [];
            var cursor = parseDate(startStr);
            var end = parseDate(endStr);
            if (!cursor || !end) return cols;
            var prevMonth = -1;
            while (cursor <= end) {
                var m = cursor.getMonth();
                cols.push({
                    date: dateToStr(cursor),
                    day: cursor.getDate(),
                    dow: cursor.getDay(),
                    month: m,
                    year: cursor.getFullYear(),
                    newMonth: (m !== prevMonth)
                });
                prevMonth = m;
                cursor = new Date(cursor.getFullYear(), cursor.getMonth(), cursor.getDate() + 1);
            }
            return cols;
        }

        // ── Core ────────────────────────────────────────

        function loadCalendar() {
            updateMonthLabel();
            container.innerHTML = '<div class="cosiana-calendar-loading"><div class="cosiana-loading-spinner"></div><span>Loading calendar...</span></div>';

            var range = getDateRange();
            var url = l10n.ajaxUrl + '?action=cosiana_calendar_data&nonce=' + encodeURIComponent(l10n.calendarNonce)
                + '&property_id=' + propertyId
                + '&start_date=' + encodeURIComponent(range.start)
                + '&end_date=' + encodeURIComponent(range.end);

            fetch(url, { credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(json) {
                    if (json.success) { calendarData = json.data; renderCalendar(calendarData); }
                    else { container.innerHTML = '<div class="cosiana-calendar-empty"><span class="dashicons dashicons-warning"></span><p>' + escHtml(json.data && json.data.message || 'Error loading calendar.') + '</p></div>'; }
                })
                .catch(function() {
                    container.innerHTML = '<div class="cosiana-calendar-empty"><span class="dashicons dashicons-warning"></span><p>Network error. Please try again.</p></div>';
                });
        }

        function updateMonthLabel() {
            if (!monthLabel) return;
            if (viewMode === 'custom' && customStart && customEnd) {
                monthLabel.textContent = formatDate(customStart) + ' — ' + formatDate(customEnd);
                return;
            }
            if (viewMode === 1) {
                var date = new Date(currentYear, currentMonth - 1, 1);
                var text = date.toLocaleDateString('vi-VN', { month: 'long', year: 'numeric' });
                monthLabel.textContent = text.charAt(0).toUpperCase() + text.slice(1);
            } else {
                var first = new Date(currentYear, currentMonth - 1, 1);
                var last = new Date(currentYear, currentMonth - 1 + viewMode - 1, 1);
                var fmtFirst = first.toLocaleDateString('vi-VN', { month: 'short', year: 'numeric' });
                var fmtLast = last.toLocaleDateString('vi-VN', { month: 'short', year: 'numeric' });
                monthLabel.textContent = fmtFirst + ' — ' + fmtLast;
            }
        }

        function renderCalendar(data) {
            var units = data.units || [];
            var occupancy = data.occupancy || [];
            var today = new Date();
            var range = getDateRange();
            var cols = buildDayColumns(range.start, range.end);
            var totalDays = cols.length;

            if (units.length === 0) {
                container.innerHTML = '<div class="cosiana-calendar-empty"><span class="dashicons dashicons-admin-home"></span><p>No units found for this property.</p></div>';
                if (statsBar) statsBar.style.display = 'none';
                return;
            }

            // Occupancy lookup
            var occMap = {};
            occupancy.forEach(function(o) {
                var uid = parseInt(o.unit_id, 10);
                if (!occMap[uid]) occMap[uid] = [];
                occMap[uid].push({ start: o.start_date, end: o.end_date, tenant: o.tenant_name || '', status: o.status || 'active', contractId: o.id });
            });

            updateStats(units, occMap);

            // Group units by room_type_name
            var groups = {};
            var groupOrder = [];
            units.forEach(function(u) {
                var g = u.room_type_name || 'Other';
                if (!groups[g]) { groups[g] = []; groupOrder.push(g); }
                groups[g].push(u);
            });

            // Determine if multi-month: show month separator headers
            var showMonthHeaders = (viewMode !== 1) || (viewMode === 'custom' && totalDays > 31);

            var html = '<div class="cosiana-calendar-grid" style="grid-template-columns: 160px repeat(' + totalDays + ', minmax(24px, 1fr));">';

            // Month header row (spans across months)
            if (showMonthHeaders) {
                html += '<div class="cosiana-cal-cell cosiana-cal-cell--corner"></div>';
                var spanStart = 0;
                for (var ci = 0; ci < cols.length; ci++) {
                    var isLast = (ci === cols.length - 1);
                    var nextDiffMonth = isLast || cols[ci + 1].month !== cols[ci].month || cols[ci + 1].year !== cols[ci].year;
                    if (nextDiffMonth) {
                        var spanLen = ci - spanStart + 1;
                        var mDate = new Date(cols[spanStart].year, cols[spanStart].month, 1);
                        var mLabel = mDate.toLocaleDateString('vi-VN', { month: 'long', year: 'numeric' });
                        mLabel = mLabel.charAt(0).toUpperCase() + mLabel.slice(1);
                        html += '<div class="cosiana-cal-cell cosiana-cal-month-header" style="grid-column: span ' + spanLen + ';">' + escHtml(mLabel) + '</div>';
                        spanStart = ci + 1;
                    }
                }
            }

            // Day header row
            html += '<div class="cosiana-cal-cell cosiana-cal-cell--corner">Unit</div>';
            var dayNames = ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'];
            for (var di = 0; di < cols.length; di++) {
                var col = cols[di];
                var dateObj = parseDate(col.date);
                var isToday = sameDay(dateObj, today);
                var isWeekend = (col.dow === 0 || col.dow === 6);
                var cls = 'cosiana-cal-cell cosiana-cal-cell--header';
                if (isToday) cls += ' cosiana-cal-cell--today';
                if (isWeekend) cls += ' cosiana-cal-cell--weekend';
                if (col.newMonth && di > 0) cls += ' cosiana-cal-cell--month-start';
                html += '<div class="' + cls + '"><span class="cosiana-cal-dow">' + dayNames[col.dow] + '</span><span class="cosiana-cal-dom' + (isToday ? ' cosiana-cal-dom--today' : '') + '">' + col.day + '</span></div>';
            }

            // Grouped unit rows
            groupOrder.forEach(function(groupName) {
                html += '<div class="cosiana-cal-group" style="grid-column: 1 / -1;"><span class="cosiana-cal-group__name">' + escHtml(groupName) + '</span><span class="cosiana-cal-group__count">' + groups[groupName].length + ' units</span></div>';

                groups[groupName].forEach(function(unit, rowIdx) {
                    var uid = parseInt(unit.id, 10);
                    var price = parseInt(unit.base_price, 10) || 0;
                    var unitOcc = occMap[uid] || [];
                    var isOccupied = unitOcc.length > 0;

                    html += '<div class="cosiana-cal-cell cosiana-cal-cell--unit' + (rowIdx % 2 ? ' cosiana-cal-cell--alt' : '') + '">' +
                        '<span class="cosiana-cal-unit__code">' + escHtml(unit.code) + '</span>' +
                        '<span class="cosiana-cal-unit__price">' + formatMoney(price) + '</span>' +
                        '<span class="cosiana-cal-unit__dot cosiana-cal-unit__dot--' + (isOccupied ? 'occupied' : 'available') + '"></span>' +
                        '</div>';

                    for (var di = 0; di < cols.length; di++) {
                        var col = cols[di];
                        var dateStr = col.date;
                        var occ = findOccupancy(unitOcc, dateStr);
                        var dateObj2 = parseDate(dateStr);
                        var isToday2 = sameDay(dateObj2, today);
                        var isWeekend2 = (col.dow === 0 || col.dow === 6);
                        var cellCls = 'cosiana-cal-cell cosiana-cal-day' + (rowIdx % 2 ? ' cosiana-cal-cell--alt' : '');
                        if (isToday2) cellCls += ' cosiana-cal-day--today-col';
                        if (isWeekend2) cellCls += ' cosiana-cal-day--weekend-col';
                        if (col.newMonth && di > 0) cellCls += ' cosiana-cal-cell--month-start';

                        if (occ) {
                            cellCls += ' cosiana-cal-day--occupied cosiana-cal-day--' + occ.status;
                            var barHtml = '';
                            if (isBarStart(dateStr, occ, cols)) {
                                var barDays = calcBarDays(dateStr, occ.end, cols);
                                barHtml = '<div class="cosiana-bar cosiana-bar--' + occ.status + '"' +
                                    ' style="width: calc(' + (barDays * 100) + '% + ' + ((barDays - 1) * 1) + 'px);"' +
                                    ' data-contract-id="' + occ.contractId + '"' +
                                    ' data-tooltip="' + escAttr(occ.tenant + '\n' + formatDate(occ.start) + ' — ' + formatDate(occ.end)) + '">' +
                                    '<span class="cosiana-bar__text">' + escHtml(occ.tenant) + '</span></div>';
                            }
                            html += '<div class="' + cellCls + '" data-date="' + dateStr + '" data-unit="' + uid + '">' + barHtml + '</div>';
                        } else {
                            html += '<div class="' + cellCls + '" data-date="' + dateStr + '" data-unit="' + uid + '"' +
                                ' data-unit-code="' + escAttr(unit.code) + '"' +
                                ' data-room-type="' + escAttr(unit.room_type_name) + '"' +
                                ' data-base-price="' + price + '"></div>';
                        }
                    }
                });
            });

            html += '</div>';
            container.innerHTML = html;

            container.querySelectorAll('.cosiana-cal-day:not(.cosiana-cal-day--occupied)').forEach(function(cell) {
                cell.addEventListener('click', function() { handleCellClick(cell); });
            });

            container.querySelectorAll('.cosiana-bar[data-tooltip]').forEach(function(bar) {
                bar.addEventListener('mouseenter', function(e) { showTooltip(e, bar.dataset.tooltip); });
                bar.addEventListener('mouseleave', hideTooltip);
                bar.addEventListener('click', function(e) {
                    e.stopPropagation();
                    hideTooltip();
                    var cid = parseInt(bar.dataset.contractId, 10);
                    if (cid) openDetailPanel(cid);
                });
                bar.style.cursor = 'pointer';
            });
        }

        function updateStats(units, occMap) {
            if (!statsBar) return;
            var total = units.length;
            var occupied = 0;
            var todayStr = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());
            units.forEach(function(u) {
                var uid = parseInt(u.id, 10);
                var uOcc = occMap[uid] || [];
                for (var i = 0; i < uOcc.length; i++) {
                    if (todayStr >= uOcc[i].start && todayStr <= uOcc[i].end && uOcc[i].status === 'active') {
                        occupied++; break;
                    }
                }
            });
            var available = total - occupied;
            var rate = total > 0 ? Math.round((occupied / total) * 100) : 0;

            var el = function(id) { return document.getElementById(id); };
            el('cosiana-stat-total').textContent = total;
            el('cosiana-stat-occupied').textContent = occupied;
            el('cosiana-stat-available').textContent = available;
            el('cosiana-stat-rate').textContent = rate + '%';
            statsBar.style.display = 'flex';
        }

        // ── Tooltip ──────────────────────────────────

        var tooltipEl = null;

        function showTooltip(e, text) {
            if (!tooltipEl) {
                tooltipEl = document.createElement('div');
                tooltipEl.className = 'cosiana-tooltip';
                document.body.appendChild(tooltipEl);
            }
            tooltipEl.textContent = text;
            tooltipEl.style.display = 'block';
            positionTooltip(e);
        }

        function positionTooltip(e) {
            if (!tooltipEl) return;
            tooltipEl.style.left = (e.pageX + 12) + 'px';
            tooltipEl.style.top = (e.pageY - 10) + 'px';
        }

        function hideTooltip() {
            if (tooltipEl) tooltipEl.style.display = 'none';
        }

        // ── Selection + Panel ─────────────────────────

        function handleCellClick(cell) {
            var unitId = parseInt(cell.dataset.unit, 10);
            var dateStr = cell.dataset.date;

            if (!selectState.selecting || selectState.unitId !== unitId) {
                clearSelection();
                selectState = { unitId: unitId, startDay: dateStr, endDay: null, selecting: true };
                cell.classList.add('cosiana-cal-day--selected', 'cosiana-cal-day--select-start');
            } else {
                selectState.endDay = dateStr;
                selectState.selecting = false;
                if (selectState.startDay > selectState.endDay) {
                    var tmp = selectState.startDay; selectState.startDay = selectState.endDay; selectState.endDay = tmp;
                }
                highlightRange();
                openBookingPanel(cell);
            }
        }

        function clearSelection() {
            container.querySelectorAll('.cosiana-cal-day--selected, .cosiana-cal-day--select-start, .cosiana-cal-day--select-end').forEach(function(el) {
                el.classList.remove('cosiana-cal-day--selected', 'cosiana-cal-day--select-start', 'cosiana-cal-day--select-end');
            });
            selectState = { unitId: null, startDay: null, endDay: null, selecting: false };
        }

        function highlightRange() {
            if (!selectState.startDay || !selectState.endDay || !selectState.unitId) return;
            container.querySelectorAll('.cosiana-cal-day[data-unit="' + selectState.unitId + '"]').forEach(function(cell) {
                var d = cell.dataset.date;
                if (d >= selectState.startDay && d <= selectState.endDay) {
                    cell.classList.add('cosiana-cal-day--selected');
                    if (d === selectState.startDay) cell.classList.add('cosiana-cal-day--select-start');
                    if (d === selectState.endDay) cell.classList.add('cosiana-cal-day--select-end');
                }
            });
        }

        function openBookingPanel(cell) {
            if (!bookingPanel) return;
            document.getElementById('cosiana-bf-unit-id').value = selectState.unitId;
            document.getElementById('cosiana-bf-unit-code').textContent = cell.dataset.unitCode || '';
            document.getElementById('cosiana-bf-unit-type').textContent = cell.dataset.roomType || '';

            startDateInput.value = selectState.startDay || '';
            endDateInput.value = selectState.endDay || '';
            rentInput.value = parseInt(cell.dataset.basePrice, 10) || 0;
            depositInput.value = '0';
            if (depositDeducted) depositDeducted.checked = false;
            if (depositMethodSelect) depositMethodSelect.value = '';
            if (txnRefWrap) txnRefWrap.style.display = 'none';
            if (txnRefInput) txnRefInput.value = '';
            var notesInput = document.getElementById('cosiana-bf-notes');
            if (notesInput) notesInput.value = '';
            if (paymentMonths) paymentMonths.value = '1';

            tenantIdInput.value = '';
            resetCreateForm();
            clearTenantSelection();

            updateInvoicePreview();
            checkConflicts();

            if (overlay) { overlay.style.display = 'block'; }
            bookingPanel.style.display = 'flex';
            requestAnimationFrame(function() {
                if (overlay) overlay.classList.add('cosiana-booking-overlay--open');
                bookingPanel.classList.add('cosiana-booking-panel--open');
            });
        }

        function closePanel() {
            if (!bookingPanel) return;
            if (overlay) overlay.classList.remove('cosiana-booking-overlay--open');
            bookingPanel.classList.remove('cosiana-booking-panel--open');
            setTimeout(function() {
                if (overlay) overlay.style.display = 'none';
                bookingPanel.style.display = 'none';
            }, 300);
            clearSelection();
        }

        // ── Contract Detail Panel ─────────────────────

        var detailOverlay = document.getElementById('cosiana-detail-overlay');
        var detailPanel = document.getElementById('cosiana-detail-panel');
        var detailContent = document.getElementById('cosiana-detail-content');
        var closeDetailBtn = document.getElementById('cosiana-close-detail');

        if (closeDetailBtn) closeDetailBtn.addEventListener('click', closeDetailPanel);
        if (detailOverlay) detailOverlay.addEventListener('click', closeDetailPanel);
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && detailPanel && detailPanel.style.display !== 'none') closeDetailPanel();
        });

        function openDetailPanel(contractId) {
            if (!detailPanel || !detailContent) return;

            detailContent.innerHTML = '<div class="cosiana-calendar-loading"><div class="cosiana-loading-spinner"></div><span>Loading...</span></div>';
            if (detailOverlay) { detailOverlay.style.display = 'block'; }
            detailPanel.style.display = 'flex';
            requestAnimationFrame(function() {
                if (detailOverlay) detailOverlay.classList.add('cosiana-booking-overlay--open');
                detailPanel.classList.add('cosiana-booking-panel--open');
            });

            var url = l10n.ajaxUrl + '?action=cosiana_contract_detail&nonce=' + encodeURIComponent(l10n.calendarNonce)
                + '&contract_id=' + contractId;

            fetch(url, { credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(json) {
                    if (json.success) {
                        renderDetailPanel(json.data);
                    } else {
                        detailContent.innerHTML = '<div class="cosiana-calendar-empty"><span class="dashicons dashicons-warning"></span><p>' + escHtml(json.data && json.data.message || 'Error') + '</p></div>';
                    }
                })
                .catch(function() {
                    detailContent.innerHTML = '<div class="cosiana-calendar-empty"><span class="dashicons dashicons-warning"></span><p>Network error.</p></div>';
                });
        }

        function closeDetailPanel() {
            if (!detailPanel) return;
            if (detailOverlay) detailOverlay.classList.remove('cosiana-booking-overlay--open');
            detailPanel.classList.remove('cosiana-booking-panel--open');
            setTimeout(function() {
                if (detailOverlay) detailOverlay.style.display = 'none';
                detailPanel.style.display = 'none';
            }, 300);
        }

        function renderDetailPanel(data) {
            var c = data.contract || {};
            var t = data.tenant || {};
            var u = data.unit || {};
            var invoices = data.invoices || [];

            var statusLabels = { active: 'Active', terminated: 'Terminated', expired: 'Expired' };
            var statusLabel = statusLabels[c.status] || c.status;

            var html = '';

            // Contract header
            html += '<div class="cosiana-detail-section">';
            html += '<div class="cosiana-detail-header">';
            html += '<span class="cosiana-detail-contract-no">' + escHtml(c.contract_no) + '</span>';
            html += '<span class="cosiana-status-badge cosiana-status-badge--' + escAttr(c.status) + '">' + escHtml(statusLabel) + '</span>';
            html += '</div>';
            html += '</div>';

            // Tenant card
            html += '<div class="cosiana-detail-section">';
            html += '<div class="cosiana-detail-section__title"><span class="dashicons dashicons-admin-users"></span> Tenant</div>';
            html += '<div class="cosiana-detail-card">';
            html += '<div class="cosiana-detail-card__name">' + escHtml(t.name || '—') + '</div>';
            if (t.phone) html += '<div class="cosiana-detail-card__row"><span class="dashicons dashicons-phone"></span> <a href="tel:' + escAttr(t.phone) + '">' + escHtml(t.phone) + '</a></div>';
            if (t.email) html += '<div class="cosiana-detail-card__row"><span class="dashicons dashicons-email"></span> <a href="mailto:' + escAttr(t.email) + '">' + escHtml(t.email) + '</a></div>';
            html += '</div>';
            html += '</div>';

            // Unit info
            html += '<div class="cosiana-detail-section">';
            html += '<div class="cosiana-detail-section__title"><span class="dashicons dashicons-admin-home"></span> Unit</div>';
            html += '<div class="cosiana-detail-card">';
            html += '<div class="cosiana-detail-card__name">' + escHtml(u.code || '—') + '</div>';
            if (u.room_type_name) html += '<div class="cosiana-detail-card__row cosiana-detail-card__muted">' + escHtml(u.room_type_name) + '</div>';
            html += '</div>';
            html += '</div>';

            // Contract details
            html += '<div class="cosiana-detail-section">';
            html += '<div class="cosiana-detail-section__title"><span class="dashicons dashicons-calendar"></span> Contract Period</div>';
            html += '<div class="cosiana-detail-grid">';
            html += '<div class="cosiana-detail-grid__item"><span class="cosiana-detail-grid__label">From</span><span class="cosiana-detail-grid__value">' + formatDate(c.start_date) + '</span></div>';
            html += '<div class="cosiana-detail-grid__item"><span class="cosiana-detail-grid__label">To</span><span class="cosiana-detail-grid__value">' + formatDate(c.end_date) + '</span></div>';
            html += '</div>';
            html += '</div>';

            // Financials
            html += '<div class="cosiana-detail-section">';
            html += '<div class="cosiana-detail-section__title"><span class="dashicons dashicons-money-alt"></span> Financials</div>';
            html += '<div class="cosiana-detail-grid">';
            html += '<div class="cosiana-detail-grid__item"><span class="cosiana-detail-grid__label">Rent</span><span class="cosiana-detail-grid__value">' + formatMoney(c.rent_amount) + '</span></div>';
            html += '<div class="cosiana-detail-grid__item"><span class="cosiana-detail-grid__label">Deposit</span><span class="cosiana-detail-grid__value">' + formatMoney(c.deposit_amount) + '</span></div>';
            html += '<div class="cosiana-detail-grid__item"><span class="cosiana-detail-grid__label">Payment Cycle</span><span class="cosiana-detail-grid__value">' + c.payment_months + ' month(s)</span></div>';
            html += '</div>';
            html += '</div>';

            // Invoices
            if (invoices.length > 0) {
                html += '<div class="cosiana-detail-section">';
                html += '<div class="cosiana-detail-section__title"><span class="dashicons dashicons-media-spreadsheet"></span> Invoices (' + invoices.length + ')</div>';
                html += '<div class="cosiana-detail-invoices">';
                invoices.forEach(function(inv) {
                    var invStatusCls = 'cosiana-inv-status--' + (inv.status || 'pending');
                    html += '<div class="cosiana-detail-inv">';
                    html += '<div class="cosiana-detail-inv__top">';
                    html += '<span class="cosiana-detail-inv__no">' + escHtml(inv.invoice_no) + '</span>';
                    html += '<span class="cosiana-detail-inv__badge ' + invStatusCls + '">' + escHtml(inv.status) + '</span>';
                    html += '</div>';
                    html += '<div class="cosiana-detail-inv__bottom">';
                    html += '<span class="cosiana-detail-inv__period">' + formatDate(inv.start_date) + ' — ' + formatDate(inv.end_date) + '</span>';
                    html += '<span class="cosiana-detail-inv__amount">' + formatMoney(inv.amount) + '</span>';
                    html += '</div>';
                    if (inv.due_date) {
                        html += '<div class="cosiana-detail-inv__due">Due: ' + formatDate(inv.due_date) + '</div>';
                    }
                    html += '</div>';
                });
                html += '</div>';
                html += '</div>';
            }

            // Actions
            html += '<div class="cosiana-detail-actions">';
            html += '<a href="' + escAttr(l10n.adminUrl || '') + 'admin.php?page=cosiana-rental-contracts&action=edit&id=' + c.id + '" class="cosiana-btn cosiana-btn--primary">';
            html += '<span class="dashicons dashicons-edit"></span> Edit Contract</a>';
            html += '</div>';

            detailContent.innerHTML = html;
        }

        // ── Tenant Search ────────────────────────────

        function searchTenants(keyword) {
            var url = l10n.ajaxUrl + '?action=cosiana_search_tenants&nonce=' + encodeURIComponent(l10n.calendarNonce)
                + '&keyword=' + encodeURIComponent(keyword);

            fetch(url, { credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(json) {
                    if (json.success && json.data.length > 0) showTenantResults(json.data);
                    else {
                        tenantResults.innerHTML = '<div class="cosiana-autocomplete-empty"><span class="dashicons dashicons-search"></span> ' + escHtml(l10n.noResults || 'No results found.') + '</div>';
                        tenantResults.style.display = 'block';
                    }
                });
        }

        function showTenantResults(tenants) {
            var html = '';
            tenants.forEach(function(t) {
                html += '<div class="cosiana-autocomplete-item" data-id="' + t.id + '" data-name="' + escAttr(t.name) + '" data-phone="' + escAttr(t.phone || '') + '" data-email="' + escAttr(t.email || '') + '">' +
                    '<span class="cosiana-autocomplete-item__name">' + escHtml(t.name) + '</span>' +
                    (t.phone ? '<span class="cosiana-autocomplete-item__phone">' + escHtml(t.phone) + '</span>' : '') +
                    '</div>';
            });
            tenantResults.innerHTML = html;
            tenantResults.style.display = 'block';
            tenantResults.querySelectorAll('.cosiana-autocomplete-item').forEach(function(item) {
                item.addEventListener('mousedown', function(e) {
                    e.preventDefault();
                    selectTenant(parseInt(item.dataset.id, 10), item.dataset.name, item.dataset.phone || '', item.dataset.email || '');
                });
            });
        }

        function selectTenant(id, name, phone, email) {
            tenantIdInput.value = id;
            tenantName.textContent = name;
            var tenantPhone = document.getElementById('cosiana-bf-tenant-phone');
            var tenantEmail = document.getElementById('cosiana-bf-tenant-email');
            if (tenantPhone) tenantPhone.textContent = phone || '\u2014';
            if (tenantEmail) tenantEmail.textContent = email || '\u2014';
            tenantSelected.style.display = '';
            hideTenantResults();
            hideTenantTabs();
        }

        function hideTenantResults() { if (tenantResults) tenantResults.style.display = 'none'; }

        // ── Invoice Preview ──────────────────────────

        function updateInvoicePreview() {
            var previewEl = document.getElementById('cosiana-invoice-preview');
            if (!previewEl) return;

            var start = startDateInput ? startDateInput.value : '';
            var end = endDateInput ? endDateInput.value : '';
            var rent = rentInput ? parseInt(rentInput.value, 10) || 0 : 0;
            var deposit = depositInput ? parseInt(depositInput.value, 10) || 0 : 0;
            var deducted = depositDeducted ? depositDeducted.checked : false;
            var months = paymentMonths ? parseInt(paymentMonths.value, 10) || 1 : 1;

            if (!start || !end || rent <= 0) {
                previewEl.innerHTML = '<div class="cosiana-invoice-preview__empty"><span class="dashicons dashicons-editor-table"></span><p>Fill in the dates and rent amount to see invoices.</p></div>';
                return;
            }

            var periods = calculatePeriods(start, end, months);
            if (periods.length === 0) {
                previewEl.innerHTML = '<div class="cosiana-invoice-preview__empty"><span class="dashicons dashicons-warning"></span><p>Invalid date range.</p></div>';
                return;
            }

            var hasDeposit = deducted && deposit > 0;
            var html = '<table><thead><tr><th>#</th><th>' + escHtml(l10n.period || 'Period') + '</th>';
            if (hasDeposit) {
                html += '<th class="cosiana-money">' + escHtml(l10n.originalAmount || 'Original') + '</th>';
                html += '<th class="cosiana-money">' + escHtml(l10n.deduction || 'Deduction') + '</th>';
            }
            html += '<th class="cosiana-money">' + escHtml(l10n.amount || 'Amount') + '</th></tr></thead><tbody>';
            var totalAmount = 0;
            var totalOriginal = 0;
            var totalDeduction = 0;
            var remainingDeposit = hasDeposit ? deposit : 0;
            periods.forEach(function(p, idx) {
                var amount = rent * p.months;
                if (p.extraDays > 0) {
                    amount += Math.round(rent / p.daysInMonth * p.extraDays);
                }
                var originalAmount = amount;
                var deductedHere = 0;
                if (remainingDeposit > 0) {
                    deductedHere = Math.min(remainingDeposit, amount);
                    amount -= deductedHere;
                    remainingDeposit -= deductedHere;
                }
                totalAmount += amount;
                totalOriginal += originalAmount;
                totalDeduction += deductedHere;
                var periodLabel = '';
                if (p.months > 0 && p.extraDays > 0) {
                    periodLabel = p.months + ' ' + escHtml(l10n.months || 'month(s)') + ' + ' + p.extraDays + ' ' + escHtml(l10n.days || 'day(s)');
                } else if (p.months > 0) {
                    periodLabel = p.months + ' ' + escHtml(l10n.months || 'month(s)');
                } else {
                    periodLabel = p.extraDays + ' ' + escHtml(l10n.days || 'day(s)');
                }
                html += '<tr><td>' + (idx + 1) + '</td><td>' + formatDate(p.start) + ' — ' + formatDate(p.end) +
                    '<span class="cosiana-invoice-months">' + periodLabel + '</span></td>';
                if (hasDeposit) {
                    html += '<td class="cosiana-money">' + formatMoney(originalAmount) + '</td>';
                    html += '<td class="cosiana-money">' + (deductedHere > 0 ? '<span class="cosiana-invoice-deduct">-' + formatMoney(deductedHere) + '</span>' : '—') + '</td>';
                }
                html += '<td class="cosiana-money">' + formatMoney(amount) + '</td></tr>';
            });
            var colSpan = hasDeposit ? 2 : 2;
            html += '</tbody><tfoot><tr class="cosiana-preview-total"><td colspan="' + colSpan + '">Total (' + periods.length + ' invoices)</td>';
            if (hasDeposit) {
                html += '<td class="cosiana-money">' + formatMoney(totalOriginal) + '</td>';
                html += '<td class="cosiana-money"><span class="cosiana-invoice-deduct">-' + formatMoney(totalDeduction) + '</span></td>';
            }
            html += '<td class="cosiana-money">' + formatMoney(totalAmount) + '</td></tr></tfoot></table>';
            previewEl.innerHTML = html;
        }

        function calculatePeriods(startStr, endStr, payMonths) {
            var start = parseDate(startStr), end = parseDate(endStr);
            if (!start || !end || start > end) return [];

            // Step 1: Split into calendar-month slices
            var slices = [];
            var cur = new Date(start);
            while (cur <= end) {
                var monthEnd = new Date(cur.getFullYear(), cur.getMonth() + 1, 0); // last day of cur's month
                var sliceEnd = monthEnd > end ? new Date(end) : monthEnd;
                var firstOfMonth = new Date(cur.getFullYear(), cur.getMonth(), 1);
                var lastOfMonth = new Date(cur.getFullYear(), cur.getMonth() + 1, 0);
                var isFull = (cur.getTime() === firstOfMonth.getTime() && sliceEnd.getTime() === lastOfMonth.getTime());
                var dim = lastOfMonth.getDate();
                var days = Math.round((sliceEnd - cur) / 86400000) + 1;
                slices.push({ start: new Date(cur), end: new Date(sliceEnd), full: isFull, days: days, daysInMonth: dim });
                cur = new Date(sliceEnd.getFullYear(), sliceEnd.getMonth(), sliceEnd.getDate() + 1);
            }

            // Step 2: Group by pay cycle
            var periods = [];
            var i = 0;
            while (i < slices.length) {
                var s = slices[i];
                // Partial month at start or end → standalone invoice
                if (!s.full) {
                    periods.push({
                        start: dateToStr(s.start), end: dateToStr(s.end),
                        months: 0, extraDays: s.days, daysInMonth: s.daysInMonth
                    });
                    i++;
                    continue;
                }
                // Collect up to payMonths consecutive full months
                var groupStart = s.start;
                var groupEnd = s.end;
                var mCount = 1;
                while (mCount < payMonths && i + mCount < slices.length && slices[i + mCount].full) {
                    groupEnd = slices[i + mCount].end;
                    mCount++;
                }
                periods.push({
                    start: dateToStr(groupStart), end: dateToStr(groupEnd),
                    months: mCount, extraDays: 0, daysInMonth: 0
                });
                i += mCount;
            }
            return periods;
        }

        // ── Conflict Check ─────────────────────────

        function checkConflicts() {
            var conflictEl = document.getElementById('cosiana-bf-conflict');
            if (!conflictEl) return;

            var unitId = document.getElementById('cosiana-bf-unit-id');
            var uid = unitId ? parseInt(unitId.value, 10) : 0;
            var start = startDateInput ? startDateInput.value : '';
            var end = endDateInput ? endDateInput.value : '';

            if (!uid || !start || !end || !calendarData) {
                conflictEl.style.display = 'none';
                return;
            }

            var occupancy = calendarData.occupancy || [];
            var conflicts = [];
            for (var i = 0; i < occupancy.length; i++) {
                var o = occupancy[i];
                if (parseInt(o.unit_id, 10) !== uid) continue;
                // Overlap: contractStart <= bookingEnd AND contractEnd >= bookingStart
                if (o.start_date <= end && o.end_date >= start) {
                    conflicts.push(o);
                }
            }

            if (conflicts.length === 0) {
                conflictEl.style.display = 'none';
                return;
            }

            var html = '<span class="dashicons dashicons-warning"></span> ';
            conflicts.forEach(function(c, idx) {
                if (idx > 0) html += '<br>';
                html += escHtml(l10n.conflictWarning || 'This unit has an existing contract') + ': ' +
                    formatDate(c.start_date) + ' — ' + formatDate(c.end_date) +
                    ' (' + escHtml(c.tenant_name || c.tenant || '') + ', ' + escHtml(c.status || '') + ')';
            });
            conflictEl.innerHTML = html;
            conflictEl.style.display = 'block';
        }

        // ── Form Validation ────────────────────────

        var bookingForm = document.getElementById('cosiana-booking-form');
        if (bookingForm) {
            bookingForm.addEventListener('submit', function(e) {
                var errors = [];

                // Tenant
                if (!tenantIdInput || !tenantIdInput.value) {
                    errors.push(l10n.vTenant || 'Please select or create a tenant.');
                }

                // Dates
                var start = startDateInput ? startDateInput.value : '';
                var end = endDateInput ? endDateInput.value : '';
                if (!start) {
                    errors.push(l10n.vStartDate || 'Please enter a start date.');
                }
                if (!end) {
                    errors.push(l10n.vEndDate || 'Please enter an end date.');
                }
                if (start && end && start >= end) {
                    errors.push(l10n.vDateRange || 'End date must be after start date.');
                }

                // Rent
                var rent = rentInput ? parseInt(rentInput.value, 10) || 0 : 0;
                if (rent <= 0) {
                    errors.push(l10n.vRent || 'Please enter a valid rent amount.');
                }

                // Deposit
                var deposit = depositInput ? parseInt(depositInput.value, 10) : 0;
                if (isNaN(deposit) || deposit < 0) {
                    errors.push(l10n.vDeposit || 'Deposit amount must be 0 or greater.');
                }

                if (errors.length > 0) {
                    e.preventDefault();
                    cosianaToast(errors.join('\n'), 'error');
                }
            });
        }

        // ── Helpers ──────────────────────────────────

        function sameDay(a, b) { return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate(); }
        function findOccupancy(arr, d) { for (var i = 0; i < arr.length; i++) { if (d >= arr[i].start && d <= arr[i].end) return arr[i]; } return null; }
        function isBarStart(dateStr, occ, cols) { return dateStr === occ.start || (occ.start < cols[0].date && dateStr === cols[0].date); }
        function calcBarDays(s, e, cols) { var lastDate = cols[cols.length - 1].date; var ee = e <= lastDate ? e : lastDate; var a = parseDate(s), b = parseDate(ee); return (!a || !b) ? 1 : Math.max(1, Math.ceil((b - a) / 86400000) + 1); }
        function parseDate(s) { if (!s) return null; var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }
        function dateToStr(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
        function pad(n) { return n < 10 ? '0' + n : '' + n; }
        function formatMoney(a) { return a.toLocaleString('vi-VN') + ' VND'; }
        function formatDate(s) { if (!s) return ''; var p = s.split('-'); return p[2] + '/' + p[1] + '/' + p[0]; }
        function escHtml(s) { var d = document.createElement('div'); d.appendChild(document.createTextNode(s || '')); return d.innerHTML; }
        function escAttr(s) { return (s || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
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
                    cosianaToast(json.data && json.data.message ? json.data.message : 'Error', 'error');
                    return;
                }
                renderQuickPayModal(invoiceId, invoiceNo, json.data, l10n);
            })
            .catch(function() {
                cosianaToast('Failed to load invoice info.', 'error');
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
                cosianaToast('Invalid amount.', 'error');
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
                    cosianaToast(json.data && json.data.message ? json.data.message : 'Error', 'error');
                }
            })
            .catch(function() {
                submitBtn.disabled = false;
                submitBtn.textContent = l10n.quickPayConfirm || 'Confirm Payment';
                cosianaToast('Network error.', 'error');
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
                renderRefundModal(contractId, contractNo, refundable, l10n);
            });
        });
    }

    function renderRefundModal(contractId, contractNo, refundable, l10n) {
        var overlay = document.createElement('div');
        overlay.className = 'cosiana-confirm-overlay';

        var fmtMoney = function(n) { return Number(n).toLocaleString('vi-VN') + ' VND'; };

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
                    '<label>' + escHtmlGlobal(l10n.refundAmount || 'Refund Amount') + '</label>' +
                    '<input type="number" class="cosiana-refund__amount" value="' + refundable + '" min="1" max="' + refundable + '" step="1">' +
                '</div>' +
                '<div class="cosiana-quick-pay__field">' +
                    '<label>' + escHtmlGlobal(l10n.refundMethod || 'Refund Method') + '</label>' +
                    '<select class="cosiana-refund__method">' +
                        '<option value="cash">' + escHtmlGlobal(l10n.methodCash || 'Cash') + '</option>' +
                        '<option value="bank_transfer">' + escHtmlGlobal(l10n.methodBank || 'Bank Transfer') + '</option>' +
                    '</select>' +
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

        var submitBtn = modal.querySelector('.cosiana-refund__submit');
        var amountInput = modal.querySelector('.cosiana-refund__amount');
        var methodSelect = modal.querySelector('.cosiana-refund__method');

        submitBtn.addEventListener('click', function() {
            var amount = parseInt(amountInput.value, 10) || 0;
            var method = methodSelect.value;

            if (amount <= 0 || amount > refundable) {
                cosianaToast('Invalid amount.', 'error');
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

            fetch(l10n.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
            })
            .then(function(res) { return res.json(); })
            .then(function(json) {
                if (json.success) {
                    close();
                    cosianaToast(json.data.message || l10n.refundSuccess || 'Refund processed.', 'success');
                    setTimeout(function() { window.location.reload(); }, 800);
                } else {
                    submitBtn.disabled = false;
                    submitBtn.textContent = l10n.refundConfirm || 'Confirm Refund';
                    cosianaToast(json.data && json.data.message ? json.data.message : 'Error', 'error');
                }
            })
            .catch(function() {
                submitBtn.disabled = false;
                submitBtn.textContent = l10n.refundConfirm || 'Confirm Refund';
                cosianaToast('Network error.', 'error');
            });
        });

        amountInput.focus();
        amountInput.select();
    }

    // ── Contract Duration Calculator ────────────────────────

    function initContractDuration() {
        var badge = document.getElementById('cosiana-contract-duration');
        if (!badge) return;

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
            if (months > 0) parts.push(months + ' tháng');
            if (days > 0) parts.push(days + ' ngày');
            badge.textContent = parts.length > 0 ? parts.join(' ') : '---';
        }

        if (startInput) startInput.addEventListener('change', calculateDuration);
        endInput.addEventListener('change', calculateDuration);
        calculateDuration();
    }

})();
