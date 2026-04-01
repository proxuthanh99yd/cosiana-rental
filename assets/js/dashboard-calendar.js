/* Cosiana Rental — Dashboard Calendar (View Only) */
(function() {
    'use strict';

    document.addEventListener('DOMContentLoaded', function() {
        initDashboardCalendar();
    });

    /**
     * Dashboard Calendar module — view-only version of booking calendar.
     * Shows all contract statuses without booking functionality.
     */
    function initDashboardCalendar() {
        var container = document.getElementById('cosiana-dash-calendar-container');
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

        // View mode buttons
        var viewBtns = document.querySelectorAll('.cosiana-dash-view-btn');
        var customRangeEl = document.getElementById('cosiana-dash-custom-range');
        var rangeStartInput = document.getElementById('cosiana-dash-range-start');
        var rangeEndInput = document.getElementById('cosiana-dash-range-end');
        var applyRangeBtn = document.getElementById('cosiana-dash-apply-range');

        function openPopover() { if (customRangeEl) customRangeEl.classList.add('cosiana-custom-popover--open'); }
        function closePopover() { if (customRangeEl) customRangeEl.classList.remove('cosiana-custom-popover--open'); }

        viewBtns.forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                var mode = btn.dataset.mode;
                viewBtns.forEach(function(b) { b.classList.remove('cosiana-dash-view-btn--active'); });
                btn.classList.add('cosiana-dash-view-btn--active');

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
        var prevBtn = document.getElementById('cosiana-dash-prev-month');
        var nextBtn = document.getElementById('cosiana-dash-next-month');
        var todayBtn = document.getElementById('cosiana-dash-today-btn');
        var monthLabel = document.getElementById('cosiana-dash-current-month');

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
                viewBtns.forEach(function(b) { b.classList.remove('cosiana-dash-view-btn--active'); });
                var oneBtn = document.querySelector('.cosiana-dash-view-btn[data-mode="1"]');
                if (oneBtn) oneBtn.classList.add('cosiana-dash-view-btn--active');
                closePopover();
            }
            loadCalendar();
        });

        var statsBar = document.getElementById('cosiana-dash-stats-bar');

        // Listen for property change from dropdown
        container.addEventListener('cosiana:reload', function() {
            propertyId = parseInt(container.dataset.propertyId, 10) || 0;
            if (propertyId > 0) {
                loadCalendar();
            } else {
                container.innerHTML = '<div class="cosiana-calendar-empty"><span class="dashicons dashicons-building"></span><p>Please select a property to view the calendar.</p></div>';
            }
        });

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
                + '&end_date=' + encodeURIComponent(range.end)
                + '&include_expired=1';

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
                                    ' data-tooltip="' + escAttr(occ.tenant + '\n' + formatDate(occ.start) + ' — ' + formatDate(occ.end) + '\n' + translateStatus(occ.status)) + '">' +
                                    '<span class="cosiana-bar__text">' + escHtml(occ.tenant) + '</span></div>';
                            }
                            html += '<div class="' + cellCls + '" data-date="' + dateStr + '" data-unit="' + uid + '">' + barHtml + '</div>';
                        } else {
                            html += '<div class="' + cellCls + '" data-date="' + dateStr + '" data-unit="' + uid + '"></div>';
                        }
                    }
                });
            });

            html += '</div>';
            container.innerHTML = html;

            // Tooltip for bars (click to open contract detail page)
            container.querySelectorAll('.cosiana-bar[data-tooltip]').forEach(function(bar) {
                bar.addEventListener('mouseenter', function(e) { showTooltip(e, bar.dataset.tooltip); });
                bar.addEventListener('mouseleave', hideTooltip);
                bar.addEventListener('click', function(e) {
                    e.stopPropagation();
                    hideTooltip();
                    var cid = parseInt(bar.dataset.contractId, 10);
                    if (cid && l10n.adminUrl) {
                        window.location.href = l10n.adminUrl + 'admin.php?page=cosiana-rental-contracts&action=edit&id=' + cid;
                    }
                });
                bar.style.cursor = 'pointer';
            });
        }

        function updateStats(units, occMap) {
            if (!statsBar) return;
            var total = units.length;
            var occupied = 0;
            var bookingCount = 0;
            var expiredCount = 0;

            // Count unique units that have at least one contract of each status
            // within the visible date range
            var unitActive = {};
            var unitBooking = {};
            var unitExpired = {};

            units.forEach(function(u) {
                var uid = parseInt(u.id, 10);
                var uOcc = occMap[uid] || [];
                for (var i = 0; i < uOcc.length; i++) {
                    if (uOcc[i].status === 'active') unitActive[uid] = true;
                    else if (uOcc[i].status === 'booking') unitBooking[uid] = true;
                    else if (uOcc[i].status === 'expired') unitExpired[uid] = true;
                }
            });

            occupied = Object.keys(unitActive).length;
            bookingCount = Object.keys(unitBooking).length;
            expiredCount = Object.keys(unitExpired).length;
            var available = total - occupied - bookingCount;
            if (available < 0) available = 0;
            var rate = total > 0 ? Math.round((occupied / total) * 100) : 0;

            var el = function(id) { return document.getElementById(id); };
            var totalEl = el('cosiana-dash-stat-total');
            var occupiedEl = el('cosiana-dash-stat-occupied');
            var bookingEl = el('cosiana-dash-stat-booking');
            var availableEl = el('cosiana-dash-stat-available');
            var rateEl = el('cosiana-dash-stat-rate');

            if (totalEl) totalEl.textContent = total;
            if (occupiedEl) occupiedEl.textContent = occupied;
            if (bookingEl) bookingEl.textContent = bookingCount;
            if (availableEl) availableEl.textContent = available;
            if (rateEl) rateEl.textContent = rate + '%';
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

        // ── Helpers ──────────────────────────────────

        function translateStatus(status) {
            var map = {
                'active': 'Active',
                'booking': 'Booking',
                'terminated': 'Terminated',
                'expired': 'Expired'
            };
            return map[status] || status;
        }

        function findOccupancy(unitOcc, dateStr) {
            for (var i = 0; i < unitOcc.length; i++) {
                if (dateStr >= unitOcc[i].start && dateStr <= unitOcc[i].end) return unitOcc[i];
            }
            return null;
        }

        function isBarStart(dateStr, occ, cols) {
            if (dateStr === occ.start) return true;
            // Also render bar start at the first column if occupancy started before range
            if (cols.length > 0 && dateStr === cols[0].date && occ.start < dateStr) return true;
            return false;
        }

        function calcBarDays(startStr, endStr, cols) {
            var count = 0;
            var inRange = false;
            for (var i = 0; i < cols.length; i++) {
                var d = cols[i].date;
                if (d === startStr || (inRange)) {
                    inRange = true;
                    count++;
                    if (d === endStr || d >= endStr) break;
                }
            }
            return Math.max(1, count);
        }

        function parseDate(str) {
            if (!str) return null;
            var parts = str.split('-');
            if (parts.length !== 3) return null;
            return new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
        }

        function dateToStr(d) {
            return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
        }

        function pad(n) { return (n < 10 ? '0' : '') + n; }

        function sameDay(a, b) {
            return a && b && a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
        }

        function formatDate(str) {
            var d = parseDate(str);
            if (!d) return str;
            return pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + '/' + d.getFullYear();
        }

        function formatMoney(n) {
            if (n >= 1e6) return (n / 1e6).toFixed(1).replace(/\.0$/, '') + 'tr';
            if (n >= 1e3) return Math.round(n / 1e3) + 'k';
            return n.toString();
        }

        function escHtml(str) {
            if (str == null) return '';
            var div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }

        function escAttr(str) {
            if (str == null) return '';
            return str.replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        }
    }
})();
