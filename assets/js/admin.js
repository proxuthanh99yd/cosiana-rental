/* Cosiana Rental ERP Admin Scripts */
(function() {
    'use strict';

    document.addEventListener('DOMContentLoaded', function() {
        // Delete confirmation
        document.querySelectorAll('.cosiana-delete-link, a[href*="action=delete"]').forEach(function(link) {
            link.addEventListener('click', function(e) {
                if (!confirm('Are you sure you want to delete this item? This action cannot be undone.')) {
                    e.preventDefault();
                }
            });
        });
    });
})();
