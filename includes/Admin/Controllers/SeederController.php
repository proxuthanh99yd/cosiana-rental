<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Core\App;
use Cosiana\Core\Http\Request;
use Cosiana\Database\Seeder;

/**
 * Admin page controller for seeding/clearing sample data.
 *
 * Only available when WP_DEBUG is true.
 * URL: admin.php?page=cosiana-rental-seed
 */
class SeederController
{
    public function index(Request $request): void
    {
        if (!defined('WP_DEBUG') || !WP_DEBUG) {
            wp_die(esc_html__('Forbidden', 'cosiana-rental'), 403);
        }

        $container = App::getInstance()->getContainer();
        $seeder = new Seeder($container);
        $notice = '';

        // Handle actions
        $action = $request->get('do', '');

        if ($action === 'seed' && check_admin_referer('cosiana_seed_action')) {
            if ($seeder->isSeeded()) {
                $notice = '<div class="notice notice-warning"><p>Data already seeded. Clear first.</p></div>';
            } else {
                try {
                    $counts = $seeder->run();
                    $summary = [];
                    foreach ($counts as $key => $val) {
                        $summary[] = "{$key}: {$val}";
                    }
                    $notice = '<div class="notice notice-success"><p>Seeded successfully: '
                        . esc_html(implode(', ', $summary)) . '</p></div>';
                } catch (\Throwable $e) {
                    $notice = '<div class="notice notice-error"><p>Error: '
                        . esc_html($e->getMessage()) . '</p></div>';
                }
            }
        } elseif ($action === 'clear' && check_admin_referer('cosiana_clear_action')) {
            try {
                $counts = $seeder->clear();
                $summary = [];
                foreach ($counts as $key => $val) {
                    $summary[] = "{$key}: {$val}";
                }
                $notice = '<div class="notice notice-success"><p>Cleared: '
                    . esc_html(implode(', ', $summary)) . '</p></div>';
            } catch (\Throwable $e) {
                $notice = '<div class="notice notice-error"><p>Error: '
                    . esc_html($e->getMessage()) . '</p></div>';
            }
        }

        $isSeeded = $seeder->isSeeded();
        $seedUrl  = wp_nonce_url(
            admin_url('admin.php?page=cosiana-rental-seed&do=seed'),
            'cosiana_seed_action',
        );
        $clearUrl = wp_nonce_url(
            admin_url('admin.php?page=cosiana-rental-seed&do=clear'),
            'cosiana_clear_action',
        );

        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Seed Data', 'cosiana-rental'); ?></h1>

            <?php if ($notice !== '') { echo wp_kses_post($notice); } ?>

            <div class="card" style="max-width: 600px;">
                <h2 style="margin-top: 0;">Sample Data</h2>
                <p>
                    <?php if ($isSeeded): ?>
                        <span class="dashicons dashicons-yes-alt" style="color: #00a32a;"></span>
                        <strong><?php esc_html_e('Data has been seeded.', 'cosiana-rental'); ?></strong>
                    <?php else: ?>
                        <span class="dashicons dashicons-warning" style="color: #dba617;"></span>
                        <strong><?php esc_html_e('No sample data.', 'cosiana-rental'); ?></strong>
                    <?php endif; ?>
                </p>

                <table class="widefat" style="margin: 12px 0;">
                    <thead>
                        <tr>
                            <th>Entity</th>
                            <th>Count</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>Properties</td><td>2</td></tr>
                        <tr><td>Room Types</td><td>4</td></tr>
                        <tr><td>Units</td><td>12</td></tr>
                        <tr><td>Tenants</td><td>8</td></tr>
                        <tr><td>Contracts</td><td>10 (6 active, 2 terminated, 2 expired)</td></tr>
                        <tr><td>Invoices</td><td>~30</td></tr>
                        <tr><td>Payments</td><td>~15</td></tr>
                        <tr><td>Transfers</td><td>3</td></tr>
                    </tbody>
                </table>

                <p>
                    <?php if (!$isSeeded): ?>
                        <a href="<?php echo esc_url($seedUrl); ?>" class="button button-primary"
                           onclick="return confirm('This will create sample data. Continue?');">
                            <?php esc_html_e('Seed Data', 'cosiana-rental'); ?>
                        </a>
                    <?php endif; ?>

                    <a href="<?php echo esc_url($clearUrl); ?>" class="button button-link-delete"
                       onclick="return confirm('This will DELETE ALL plugin data. Are you sure?');">
                        <?php esc_html_e('Clear All Data', 'cosiana-rental'); ?>
                    </a>
                </p>
            </div>
        </div>
        <?php
    }
}
