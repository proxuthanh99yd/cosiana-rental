<?php
/**
 * Template: Contracts List
 *
 * Expected variables:
 *   $pageTitle (string)                  - Page heading
 *   $listTable (ContractListTable)       - WP_List_Table instance
 *   $createUrl (string)                  - URL for "Add New" button
 *   $slug      (string)                  - Admin page slug
 *
 * @package Cosiana\Rental
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<div class="wrap">
    <h1 class="wp-heading-inline"><?php echo esc_html($pageTitle); ?></h1>
    <a href="<?php echo esc_url($createUrl); ?>" class="page-title-action">
        <?php esc_html_e('Add New', 'cosiana-rental'); ?>
    </a>
    <hr class="wp-header-end">

    <?php include COSIANA_RENTAL_DIR . 'templates/components/notices.php'; ?>

    <?php $listTable->views(); ?>

    <form method="get">
        <input type="hidden" name="page" value="<?php echo esc_attr($slug); ?>">
        <?php if (!empty($_GET['status'])): ?>
            <input type="hidden" name="status" value="<?php echo esc_attr(sanitize_text_field($_GET['status'])); ?>">
        <?php endif; ?>
        <?php $listTable->search_box(esc_html__('Search Contracts', 'cosiana-rental'), 'contract-search'); ?>
        <?php $listTable->display(); ?>
    </form>
</div>
