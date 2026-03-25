<?php
/**
 * Template: Audit Log List
 *
 * Expected variables:
 *   $pageTitle (string)              - Page heading
 *   $listTable (AuditLogListTable)   - WP_List_Table instance
 *   $slug      (string)              - Admin page slug
 *
 * @package Cosiana\Rental
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<div class="wrap">
    <h1 class="wp-heading-inline"><?php echo esc_html($pageTitle); ?></h1>
    <hr class="wp-header-end">

    <?php include COSIANA_RENTAL_DIR . 'templates/components/notices.php'; ?>

    <?php $listTable->views(); ?>

    <form method="get">
        <input type="hidden" name="page" value="<?php echo esc_attr($slug); ?>">
        <?php if (isset($_GET['entity']) && $_GET['entity'] !== ''): ?>
            <input type="hidden" name="entity" value="<?php echo esc_attr(sanitize_text_field($_GET['entity'])); ?>">
        <?php endif; ?>
        <?php $listTable->search_box(__('Search Logs', 'cosiana-rental'), 'audit-log'); ?>
        <?php $listTable->display(); ?>
    </form>
</div>
