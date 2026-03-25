<?php
/**
 * Template: Tenant List
 *
 * Expected variables:
 *   $pageTitle (string)
 *   $listTable (TenantListTable)
 *   $createUrl (string)
 *   $slug      (string)
 *
 * @package Cosiana\Rental
 */

defined('ABSPATH') || exit;
?>
<div class="wrap">
    <?php include COSIANA_RENTAL_DIR . 'templates/components/notices.php'; ?>

    <h1 class="wp-heading-inline"><?php echo esc_html($pageTitle); ?></h1>
    <a href="<?php echo esc_url($createUrl); ?>" class="page-title-action">
        <?php esc_html_e('Add New', 'cosiana-rental'); ?>
    </a>
    <hr class="wp-header-end">

    <form method="get">
        <input type="hidden" name="page" value="<?php echo esc_attr($slug); ?>" />
        <?php
        $listTable->search_box(__('Search Tenants', 'cosiana-rental'), 'tenant-search');
        $listTable->display();
        ?>
    </form>
</div>
