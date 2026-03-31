<?php

/**
 * Template: Properties List
 *
 * Expected variables:
 *   $pageTitle (string)                - Page heading
 *   $listTable (PropertyListTable)     - WP_List_Table instance
 *   $createUrl (string)                - URL for "Add New" button
 *   $slug      (string)                - Admin page slug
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

    <form method="get">
        <input type="hidden" name="page" value="<?php echo esc_attr($slug); ?>">
        <?php $listTable->search_box(esc_html__('Search Properties', 'cosiana-rental'), 'property-search'); ?>
        <?php $listTable->display(); ?>
    </form>
</div>