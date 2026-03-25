<?php

declare(strict_types=1);

namespace Cosiana\Providers;

use Cosiana\Admin\Controllers\AuditLogController;
use Cosiana\Admin\Controllers\AvailabilityController;
use Cosiana\Admin\Controllers\ContractController;
use Cosiana\Admin\Controllers\InvoiceController;
use Cosiana\Admin\Controllers\LedgerController;
use Cosiana\Admin\Controllers\PaymentController;
use Cosiana\Admin\Controllers\PropertyController;
use Cosiana\Admin\Controllers\ReservationController;
use Cosiana\Admin\Controllers\RoomTypeController;
use Cosiana\Admin\Controllers\TenantController;
use Cosiana\Admin\Controllers\TransferController;
use Cosiana\Admin\Controllers\UnitController;
use Cosiana\Core\Events\EventDispatcher;
use Cosiana\Core\Http\Router;
use Cosiana\Core\Logging\Logger;
use Cosiana\Core\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(Logger::class, function () {
            return new Logger('cosiana-rental');
        });

        $this->container->singleton(EventDispatcher::class, function () {
            return new EventDispatcher('cosiana_rental_');
        });

        $this->container->singleton(Router::class, function ($c) {
            $config = require dirname(__DIR__, 2) . '/config/app.php';
            return new Router(
                $c,
                $config['slug'],
                'dashicons-building',
                30
            );
        });
    }

    public function boot(): void
    {
        /** @var Router $router */
        $router = $this->container->make(Router::class);
        $config = require dirname(__DIR__, 2) . '/config/app.php';

        $parentSlug = $config['slug'];
        $capability = $config['capability'];

        // Parent menu page — Dashboard
        $router->addPage(
            $parentSlug,
            $config['name'],
            $config['name'],
            $capability,
            function () {
                echo '<div class="wrap"><h1>' . esc_html__('Cosiana Rental ERP', 'cosiana-rental') . '</h1>';
                echo '<p>' . esc_html__('Welcome to Cosiana Rental ERP.', 'cosiana-rental') . '</p></div>';
            }
        );

        // Sub-pages
        $subPages = [
            [
                'slug'       => 'cosiana-rental-properties',
                'title'      => __('Properties', 'cosiana-rental'),
                'controller' => PropertyController::class,
            ],
            [
                'slug'       => 'cosiana-rental-room-types',
                'title'      => __('Room Types', 'cosiana-rental'),
                'controller' => RoomTypeController::class,
            ],
            [
                'slug'       => 'cosiana-rental-units',
                'title'      => __('Units', 'cosiana-rental'),
                'controller' => UnitController::class,
            ],
            [
                'slug'       => 'cosiana-rental-tenants',
                'title'      => __('Tenants', 'cosiana-rental'),
                'controller' => TenantController::class,
            ],
            [
                'slug'       => 'cosiana-rental-availability',
                'title'      => __('Availability', 'cosiana-rental'),
                'controller' => AvailabilityController::class,
            ],
            [
                'slug'       => 'cosiana-rental-reservations',
                'title'      => __('Reservations', 'cosiana-rental'),
                'controller' => ReservationController::class,
            ],
            [
                'slug'       => 'cosiana-rental-contracts',
                'title'      => __('Contracts', 'cosiana-rental'),
                'controller' => ContractController::class,
            ],
            [
                'slug'       => 'cosiana-rental-invoices',
                'title'      => __('Invoices', 'cosiana-rental'),
                'controller' => InvoiceController::class,
            ],
            [
                'slug'       => 'cosiana-rental-payments',
                'title'      => __('Payments', 'cosiana-rental'),
                'controller' => PaymentController::class,
            ],
            [
                'slug'       => 'cosiana-rental-transfers',
                'title'      => __('Transfers', 'cosiana-rental'),
                'controller' => TransferController::class,
            ],
            [
                'slug'       => 'cosiana-rental-ledger',
                'title'      => __('Ledger', 'cosiana-rental'),
                'controller' => LedgerController::class,
            ],
            [
                'slug'       => 'cosiana-rental-audit-logs',
                'title'      => __('Audit Logs', 'cosiana-rental'),
                'controller' => AuditLogController::class,
            ],
        ];

        foreach ($subPages as $page) {
            $router->addSubPage(
                $parentSlug,
                $page['slug'],
                $page['title'],
                $page['title'],
                $capability,
                [$page['controller'], 'index']
            );
        }

        $router->register();
    }
}
