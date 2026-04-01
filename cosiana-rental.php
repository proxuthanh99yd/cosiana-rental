<?php

/**
 * Plugin Name:       Cosiana Rental ERP
 * Plugin URI:        https://cosiana.com
 * Description:       Mini ERP for rental property management - contracts, invoicing, payments.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            Cosiana
 * Author URI:        https://cosiana.com
 * License:           Proprietary
 * Text Domain:       cosiana-rental
 * Domain Path:       /languages
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('COSIANA_RENTAL_FILE', __FILE__);
define('COSIANA_RENTAL_DIR', plugin_dir_path(__FILE__));
define('COSIANA_RENTAL_URL', plugin_dir_url(__FILE__));

$autoloader = COSIANA_RENTAL_DIR . 'vendor/autoload.php';
if (!file_exists($autoloader)) {
    add_action('admin_notices', function () {
        echo '<div class="notice notice-error"><p>';
        echo esc_html__('Cosiana Rental ERP: Please run "composer install" in the plugin directory.', 'cosiana-rental');
        echo '</p></div>';
    });
    return;
}
require_once $autoloader;

add_action('init', function () {
    load_plugin_textdomain('cosiana-rental', false, 'cosiana-rental/languages');
});

add_action('plugins_loaded', function () {
    $app = \Cosiana\Core\App::getInstance();
    $app->registerProviders([
        \Cosiana\Providers\DatabaseProvider::class,
        \Cosiana\Providers\AppServiceProvider::class,
        \Cosiana\Providers\ModuleServiceProvider::class,
        \Cosiana\Providers\EventServiceProvider::class,
    ]);
    $app->boot();

    // Auto-run pending migrations when plugin version changes
    $storedVersion = get_option('cosiana_rental_version', '0');
    if ($storedVersion !== COSIANA_RENTAL_VERSION) {
        $app->runMigrations();
        update_option('cosiana_rental_version', COSIANA_RENTAL_VERSION);
    }
}, 10);

register_activation_hook(__FILE__, function () {
    require_once COSIANA_RENTAL_DIR . 'vendor/autoload.php';

    $app = \Cosiana\Core\App::getInstance();
    $app->registerProviders([
        \Cosiana\Providers\DatabaseProvider::class,
        \Cosiana\Providers\EventServiceProvider::class,
    ]);
    $app->boot();
    $app->runMigrations();

    // Schedule cron jobs
    $cron = $app->getContainer()->make(\Cosiana\Cron\CronScheduler::class);
    $cron->scheduleAll();

    update_option('cosiana_rental_version', COSIANA_RENTAL_VERSION);
});

register_deactivation_hook(__FILE__, function () {
    // CronScheduler was already booted by EventServiceProvider during plugins_loaded.
    $app = \Cosiana\Core\App::getInstance();
    $cron = $app->getContainer()->make(\Cosiana\Cron\CronScheduler::class);
    $cron->unscheduleAll();
});
