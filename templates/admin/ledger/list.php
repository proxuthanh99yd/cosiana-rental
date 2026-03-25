<?php
/**
 * Template: Ledger List (Read-Only)
 *
 * Expected variables:
 *   $pageTitle (string)               - Page heading
 *   $listTable (LedgerListTable)      - WP_List_Table instance
 *   $slug      (string)               - Admin page slug
 *
 * @package Cosiana\Rental
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<div class="wrap">
    <h1><?php echo esc_html($pageTitle); ?></h1>

    <?php include COSIANA_RENTAL_DIR . 'templates/components/notices.php'; ?>

    <form method="get">
        <input type="hidden" name="page" value="<?php echo esc_attr($slug); ?>">
        <?php $listTable->display(); ?>
    </form>
</div>
