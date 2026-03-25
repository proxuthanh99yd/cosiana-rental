<?php
/**
 * Template: Availability List
 *
 * Expected variables:
 *   $pageTitle (string)                    - Page heading
 *   $listTable (AvailabilityListTable)     - WP_List_Table instance
 *   $createUrl (string)                    - URL for "Override Availability" button
 *   $slug      (string)                    - Admin page slug
 *
 * @package Cosiana\Rental
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<div class="wrap">
    <h1 class="wp-heading-inline"><?php echo esc_html($pageTitle); ?></h1>
    <a href="<?php echo esc_url($createUrl); ?>" class="page-title-action">
        <?php esc_html_e('Override Availability', 'cosiana-rental'); ?>
    </a>
    <hr class="wp-header-end">

    <?php include COSIANA_RENTAL_DIR . 'templates/components/notices.php'; ?>

    <form method="get">
        <input type="hidden" name="page" value="<?php echo esc_attr($slug); ?>">
        <?php $listTable->search_box('Search Units', 'availability-search'); ?>
        <?php $listTable->display(); ?>
    </form>
</div>
