<?php

declare(strict_types=1);

namespace Cosiana\Providers;

use Cosiana\Admin\Controllers\AuditLogController;
use Cosiana\Admin\Controllers\BookingCalendarController;
use Cosiana\Admin\Controllers\ContractController;
use Cosiana\Admin\Controllers\DashboardController;
use Cosiana\Admin\Controllers\InvoiceController;
use Cosiana\Admin\Controllers\LedgerController;
use Cosiana\Admin\Controllers\PaymentController;
use Cosiana\Admin\Controllers\PropertyController;
use Cosiana\Admin\Controllers\ReservationController;
use Cosiana\Admin\Controllers\RoomTypeController;
use Cosiana\Admin\Controllers\TenantController;
use Cosiana\Admin\Controllers\SeederController;
use Cosiana\Admin\Controllers\UnitController;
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
            [DashboardController::class, 'index']
        );

        // Sub-pages
        $subPages = [
            // ── Master Data ──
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
            // ── Booking ──
            [
                'slug'       => 'cosiana-rental-booking',
                'title'      => __('Booking Calendar', 'cosiana-rental'),
                'controller' => BookingCalendarController::class,
            ],
            [
                'slug'       => 'cosiana-rental-reservations',
                'title'      => __('Reservations', 'cosiana-rental'),
                'controller' => ReservationController::class,
            ],
            // ── Contracts & Billing ──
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
            // ── System ──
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

        // Menu separators
        $router->addSeparator($parentSlug, $parentSlug, __('Master Data', 'cosiana-rental'));
        $router->addSeparator($parentSlug, 'cosiana-rental-tenants', __('Booking', 'cosiana-rental'));
        $router->addSeparator($parentSlug, 'cosiana-rental-reservations', __('Contracts & Billing', 'cosiana-rental'));
        $router->addSeparator($parentSlug, 'cosiana-rental-payments', __('System', 'cosiana-rental'));

        // Dev-only: seed data page
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $router->addSubPage(
                $parentSlug,
                'cosiana-rental-seed',
                __('Seed Data', 'cosiana-rental'),
                __('Seed Data', 'cosiana-rental'),
                $capability,
                [SeederController::class, 'index']
            );
        }

        $router->register();

        // AJAX hooks for Booking Calendar
        add_action('wp_ajax_cosiana_calendar_data', function (): void {
            /** @var BookingCalendarController $controller */
            $controller = $this->container->make(BookingCalendarController::class);
            $controller->ajaxCalendarData();
        });

        add_action('wp_ajax_cosiana_search_tenants', function (): void {
            /** @var BookingCalendarController $controller */
            $controller = $this->container->make(BookingCalendarController::class);
            $controller->ajaxSearchTenants();
        });

        add_action('wp_ajax_cosiana_unit_info', function (): void {
            /** @var BookingCalendarController $controller */
            $controller = $this->container->make(BookingCalendarController::class);
            $controller->ajaxUnitInfo();
        });

        add_action('wp_ajax_cosiana_contract_detail', function (): void {
            /** @var BookingCalendarController $controller */
            $controller = $this->container->make(BookingCalendarController::class);
            $controller->ajaxContractDetail();
        });

        add_action('wp_ajax_cosiana_create_tenant', function (): void {
            /** @var BookingCalendarController $controller */
            $controller = $this->container->make(BookingCalendarController::class);
            $controller->ajaxCreateTenant();
        });

        // Quick Pay AJAX hooks
        add_action('wp_ajax_cosiana_quick_pay', function (): void {
            /** @var InvoiceController $controller */
            $controller = $this->container->make(InvoiceController::class);
            $controller->ajaxQuickPay();
        });

        add_action('wp_ajax_cosiana_invoice_info', function (): void {
            /** @var InvoiceController $controller */
            $controller = $this->container->make(InvoiceController::class);
            $controller->ajaxInvoiceInfo();
        });

        add_action('wp_ajax_cosiana_contract_info', function (): void {
            /** @var InvoiceController $controller */
            $controller = $this->container->make(InvoiceController::class);
            $controller->ajaxContractInfo();
        });

        // Refund AJAX hook
        add_action('wp_ajax_cosiana_refund', function (): void {
            /** @var ContractController $controller */
            $controller = $this->container->make(ContractController::class);
            $controller->ajaxRefund();
        });

        // Enqueue admin assets — CSS loads on all admin pages (menu separators need it),
        // JS only on plugin pages.
        add_action('admin_enqueue_scripts', function () use ($parentSlug): void {
            wp_enqueue_style(
                'cosiana-rental-admin',
                COSIANA_RENTAL_URL . 'assets/css/admin.css',
                [],
                COSIANA_RENTAL_VERSION
            );

            $screen = get_current_screen();
            if ($screen === null) {
                return;
            }

            if ($screen->id !== 'toplevel_page_' . $parentSlug
                && strpos($screen->id, '_page_' . $parentSlug) === false
            ) {
                return;
            }

            wp_enqueue_script(
                'cosiana-rental-admin',
                COSIANA_RENTAL_URL . 'assets/js/admin.js',
                [],
                COSIANA_RENTAL_VERSION,
                true
            );

            wp_localize_script('cosiana-rental-admin', 'cosianaL10n', [
                'confirmDelete'    => __('Are you sure you want to delete this item? This action cannot be undone.', 'cosiana-rental'),
                'confirmTerminate' => __('Are you sure you want to terminate this contract?', 'cosiana-rental'),
                'selectUnit'       => __('Please select a unit.', 'cosiana-rental'),
                'enterRent'        => __('Please enter a valid rent amount.', 'cosiana-rental'),
                'enterDate'        => __('Please enter an effective date.', 'cosiana-rental'),
                'futureDate'       => __('Effective date must be today or later.', 'cosiana-rental'),
                'ajaxUrl'          => admin_url('admin-ajax.php'),
                'calendarNonce'    => wp_create_nonce('cosiana_calendar_nonce'),
                'quickPayNonce'    => wp_create_nonce('cosiana_quick_pay'),
                'refundNonce'      => wp_create_nonce('cosiana_refund'),
                'invoiceFormNonce' => wp_create_nonce('cosiana_invoice_form'),
                'noResults'        => __('No results found.', 'cosiana-rental'),
                'searching'        => __('Searching...', 'cosiana-rental'),
                'selectTenant'     => __('Search tenant by name or phone...', 'cosiana-rental'),
                'invoicePreview'   => __('Invoice Preview', 'cosiana-rental'),
                'period'           => __('Period', 'cosiana-rental'),
                'amount'           => __('Amount', 'cosiana-rental'),
                'dueDate'          => __('Due Date', 'cosiana-rental'),
                'months'           => __('month(s)', 'cosiana-rental'),
                'days'             => __('day(s)', 'cosiana-rental'),
                'adminUrl'         => admin_url(),
                'tenantCreated'    => __('Tenant created successfully.', 'cosiana-rental'),
                'tenantNameReq'    => __('Please enter the tenant name.', 'cosiana-rental'),
                'creating'         => __('Creating...', 'cosiana-rental'),
                'createTenant'     => __('Create Tenant', 'cosiana-rental'),
                'quickPayTitle'    => __('Quick Pay', 'cosiana-rental'),
                'quickPayConfirm'  => __('Confirm Payment', 'cosiana-rental'),
                'quickPaySuccess'  => __('Payment recorded and verified.', 'cosiana-rental'),
                'quickPayTotal'    => __('Total Amount', 'cosiana-rental'),
                'quickPayPaid'     => __('Paid', 'cosiana-rental'),
                'quickPayDeposit'  => __('Deposit Applied', 'cosiana-rental'),
                'quickPayRemaining' => __('Remaining', 'cosiana-rental'),
                'quickPayAmount'   => __('Payment Amount', 'cosiana-rental'),
                'quickPayMethod'   => __('Payment Method', 'cosiana-rental'),
                'methodCash'       => __('Cash', 'cosiana-rental'),
                'methodBank'       => __('Bank Transfer', 'cosiana-rental'),
                'processing'       => __('Processing...', 'cosiana-rental'),
                'refundTitle'      => __('Refund Credit', 'cosiana-rental'),
                'refundConfirm'    => __('Confirm Refund', 'cosiana-rental'),
                'refundSuccess'    => __('Refund processed successfully.', 'cosiana-rental'),
                'refundAvailable'  => __('Available Credit', 'cosiana-rental'),
                'refundAmount'     => __('Refund Amount', 'cosiana-rental'),
                'refundMethod'     => __('Refund Method', 'cosiana-rental'),
            ]);
        });
    }
}
