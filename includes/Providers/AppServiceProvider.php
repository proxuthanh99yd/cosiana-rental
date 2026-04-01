<?php

declare(strict_types=1);

namespace Cosiana\Providers;

use Cosiana\Admin\Controllers\AuditLogController;
use Cosiana\Admin\Controllers\BookingCalendarController;
use Cosiana\Admin\Controllers\ContractController;
use Cosiana\Admin\Controllers\DashboardController;
use Cosiana\Admin\Controllers\ExportController;
use Cosiana\Admin\Controllers\InvoiceController;
use Cosiana\Admin\Controllers\LedgerController;
use Cosiana\Admin\Controllers\PaymentController;
use Cosiana\Admin\Controllers\PropertyController;
use Cosiana\Admin\Controllers\ReservationController;
use Cosiana\Admin\Controllers\RoomTypeController;
use Cosiana\Admin\Controllers\SettingsController;
use Cosiana\Admin\Controllers\TenantController;
use Cosiana\Admin\Controllers\SeederController;
use Cosiana\Admin\Controllers\UnitController;
use Cosiana\Admin\Controllers\VnpayController;
use Cosiana\Core\Http\Router;
use Cosiana\Core\Logging\Logger;
use Cosiana\Core\ServiceProvider;
use Cosiana\Gateway\VnpayEndpoints;
use Cosiana\Gateway\TenantPortalEndpoints;
use Cosiana\Integrations\AcfRoomTypeIntegration;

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
            [
                'slug'       => 'cosiana-rental-export',
                'title'      => __('Export', 'cosiana-rental'),
                'controller' => ExportController::class,
            ],
            [
                'slug'       => 'cosiana-rental-settings',
                'title'      => __('Settings', 'cosiana-rental'),
                'controller' => SettingsController::class,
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

        add_action('wp_ajax_cosiana_create_invoice', function (): void {
            /** @var InvoiceController $controller */
            $controller = $this->container->make(InvoiceController::class);
            $controller->ajaxCreateInvoice();
        });

        // Refund AJAX hook
        add_action('wp_ajax_cosiana_refund', function (): void {
            /** @var ContractController $controller */
            $controller = $this->container->make(ContractController::class);
            $controller->ajaxRefund();
        });

        // Change Unit AJAX hooks
        add_action('wp_ajax_cosiana_available_units', function (): void {
            /** @var ContractController $controller */
            $controller = $this->container->make(ContractController::class);
            $controller->ajaxAvailableUnits();
        });

        add_action('wp_ajax_cosiana_change_unit', function (): void {
            /** @var ContractController $controller */
            $controller = $this->container->make(ContractController::class);
            $controller->ajaxChangeUnit();
        });

        // VNPay AJAX hooks
        add_action('wp_ajax_cosiana_vnpay_create_link', function (): void {
            /** @var VnpayController $controller */
            $controller = $this->container->make(VnpayController::class);
            $controller->ajaxCreatePaymentLink();
        });

        // VNPay public endpoints (IPN + Return URL)
        $vnpayEndpoints = new VnpayEndpoints($this->container);
        $vnpayEndpoints->register();

        // Tenant payment portal (/thanh-toan/?token=xxx)
        $portalEndpoints = new TenantPortalEndpoints($this->container);
        $portalEndpoints->register();

        // ACF integration for Room Types (custom meta table)
        $acfIntegration = new AcfRoomTypeIntegration();
        $acfIntegration->register();

        // Enqueue admin assets — shared CSS on all admin pages (menu separators),
        // module CSS/JS conditionally per page.
        add_action('admin_enqueue_scripts', function () use ($parentSlug): void {
            $ver = COSIANA_RENTAL_VERSION;
            $url = COSIANA_RENTAL_URL;

            // Shared CSS: all admin pages (menu separators, badges, panels)
            wp_enqueue_style('cosiana-shared', $url . 'assets/css/shared.css', [], $ver);

            $screen = get_current_screen();
            if ($screen === null) {
                return;
            }

            $screenId = $screen->id;
            $isPluginPage = $screenId === 'toplevel_page_' . $parentSlug
                || strpos($screenId, '_page_' . $parentSlug) !== false;

            if (!$isPluginPage) {
                return;
            }

            // Shared JS: all plugin pages (toast, confirm, delete/terminate)
            wp_enqueue_script('cosiana-shared', $url . 'assets/js/shared.js', [], $ver, true);

            wp_localize_script('cosiana-shared', 'cosianaL10n', [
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
                'vnpayNonce'       => wp_create_nonce('cosiana_vnpay'),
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
                'cancelText'       => __('Cancel', 'cosiana-rental'),
                'createInvoiceTitle'   => __('Create Invoice', 'cosiana-rental'),
                'createInvoiceConfirm' => __('Create Invoice', 'cosiana-rental'),
                'createInvoiceSuccess' => __('Invoice created successfully.', 'cosiana-rental'),
                'invoiceType'          => __('Invoice Type', 'cosiana-rental'),
                'typeRent'             => __('Rent', 'cosiana-rental'),
                'typeAdjustment'       => __('Adjustment', 'cosiana-rental'),
                'periodStart'          => __('Period Start', 'cosiana-rental'),
                'periodEnd'            => __('Period End', 'cosiana-rental'),
                'totalAmount'          => __('Total Amount (VND)', 'cosiana-rental'),
                'invoiceDueDate'       => __('Due Date', 'cosiana-rental'),
                'payBtn'               => __('Pay', 'cosiana-rental'),
                'originalAmount'   => __('Original', 'cosiana-rental'),
                'deduction'        => __('Deduction', 'cosiana-rental'),
                'conflictWarning'  => __('This unit has an existing contract', 'cosiana-rental'),
                'vTenant'          => __('Please select or create a tenant.', 'cosiana-rental'),
                'vStartDate'       => __('Please enter a start date.', 'cosiana-rental'),
                'vEndDate'         => __('Please enter an end date.', 'cosiana-rental'),
                'vDateRange'       => __('End date must be after start date.', 'cosiana-rental'),
                'vRent'            => __('Please enter a valid rent amount.', 'cosiana-rental'),
                'vDeposit'         => __('Deposit amount must be 0 or greater.', 'cosiana-rental'),
                // Change Unit modal
                'changeUnitTitle'       => __('Change Unit', 'cosiana-rental'),
                'changeUnitNonce'       => wp_create_nonce('cosiana_change_unit'),
                'newUnit'               => __('New Unit', 'cosiana-rental'),
                'newRent'               => __('New Rent Amount (VND)', 'cosiana-rental'),
                'effectiveDate'         => __('Effective Date', 'cosiana-rental'),
                'priceDifference'       => __('Price Difference', 'cosiana-rental'),
                'adjustmentPreview'     => __('Adjustment Invoice Preview', 'cosiana-rental'),
                'remainingDays'         => __('Remaining days', 'cosiana-rental'),
                'proratedAmount'        => __('Prorated amount', 'cosiana-rental'),
                'changeUnitBtn'         => __('Change Unit', 'cosiana-rental'),
                'changeUnitSuccess'     => __('Unit changed successfully.', 'cosiana-rental'),
                'loadingUnits'          => __('Loading available units…', 'cosiana-rental'),
                'noUnitsAvailable'      => __('No available units.', 'cosiana-rental'),
                'selectUnitPlaceholder' => __('— Select Unit —', 'cosiana-rental'),
                // Shared error messages
                'networkError'          => __('Network error.', 'cosiana-rental'),
                'invalidAmount'         => __('Invalid amount.', 'cosiana-rental'),
                'failedLoadInvoice'     => __('Failed to load invoice info.', 'cosiana-rental'),
                'errorLoadingUnits'     => __('Error loading units.', 'cosiana-rental'),
                'errorGeneric'          => __('Error', 'cosiana-rental'),
                'currentUnit'           => __('Current unit', 'cosiana-rental'),
                'currentRent'           => __('Current rent', 'cosiana-rental'),
                'vEffectiveDate'        => __('Please enter an effective date.', 'cosiana-rental'),
                'vPeriod'               => __('Please enter the billing period.', 'cosiana-rental'),
                'vDueDate'              => __('Please enter a due date.', 'cosiana-rental'),
                'vAmount'               => __('Please enter a valid amount.', 'cosiana-rental'),
            ]);

            // Dashboard CSS + Calendar JS
            if ($screenId === 'toplevel_page_' . $parentSlug) {
                wp_enqueue_style(
                    'cosiana-dashboard',
                    $url . 'assets/css/dashboard.css',
                    ['cosiana-shared'],
                    $ver,
                );
                wp_enqueue_style(
                    'cosiana-booking-calendar',
                    $url . 'assets/css/booking-calendar.css',
                    ['cosiana-shared'],
                    $ver,
                );
                wp_enqueue_script(
                    'cosiana-dashboard-calendar',
                    $url . 'assets/js/dashboard-calendar.js',
                    ['cosiana-shared'],
                    $ver,
                    true,
                );
            }

            // Booking Calendar CSS + JS
            if (strpos($screenId, '_page_cosiana-rental-booking') !== false) {
                wp_enqueue_style('cosiana-booking-calendar', $url . 'assets/css/booking-calendar.css', ['cosiana-shared'], $ver);
                wp_enqueue_script('cosiana-booking-calendar', $url . 'assets/js/booking-calendar.js', ['cosiana-shared'], $ver, true);
            }

            // Room Types — enqueue ACF assets on edit/new forms
            if (
                strpos($screenId, '_page_cosiana-rental-room-types') !== false
                && function_exists('acf_enqueue_scripts')
            ) {
                acf_enqueue_scripts();
            }

            // Contract + Invoice CSS + JS (quick-pay used on both)
            if (strpos($screenId, '_page_cosiana-rental-contracts') !== false
                || strpos($screenId, '_page_cosiana-rental-invoices') !== false
            ) {
                wp_enqueue_style('cosiana-contract', $url . 'assets/css/contract.css', ['cosiana-shared'], $ver);
                wp_enqueue_script('cosiana-contract', $url . 'assets/js/contract.js', ['cosiana-shared'], $ver, true);
            }
        });
    }
}
