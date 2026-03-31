/* Cosiana Rental — Shared Utilities (Toast, Confirm, Delete/Terminate) */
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

    // Expose utilities for other modules
    window.cosianaToast = cosianaToast;
    window.cosianaConfirm = cosianaConfirm;
    window.escHtmlGlobal = escHtmlGlobal;

    // ── DOMContentLoaded: Delete & Terminate confirms ──

    document.addEventListener('DOMContentLoaded', function() {
        initDeleteConfirm();
        initTerminateConfirm();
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
     * Terminate contract confirmation (POST forms).
     */
    function initTerminateConfirm() {
        document.querySelectorAll('.cosiana-terminate-form').forEach(function(form) {
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                var msg = (typeof cosianaL10n !== 'undefined' && cosianaL10n.confirmTerminate)
                    ? cosianaL10n.confirmTerminate
                    : 'Are you sure you want to terminate this contract?';
                cosianaConfirm({
                    title: 'Confirm Terminate',
                    message: msg,
                    confirmText: 'Terminate',
                    confirmClass: 'cosiana-btn--danger',
                    onConfirm: function() { form.submit(); }
                });
            });
        });
    }

})();
