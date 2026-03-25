<?php

/**
 * Cosiana Rental ERP - Uninstall
 *
 * Fired when the plugin is deleted from WordPress admin.
 * Removes all database tables and options.
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$autoloader = __DIR__ . '/vendor/autoload.php';
if (!file_exists($autoloader)) {
    return;
}
require_once $autoloader;

$app = \Cosiana\Core\App::getInstance();
$app->registerProviders([
    \Cosiana\Providers\DatabaseProvider::class,
]);
$app->boot();
$app->dropAllTables();

delete_option('cosiana_rental_version');

global $wpdb;
$wpdb->query(
    "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_cosiana_rental_%'"
);
$wpdb->query(
    "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_cosiana_rental_%'"
);
