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
use Cosiana\Admin\Controllers\SeederController;
use Cosiana\Admin\Controllers\SettingsController;
use Cosiana\Admin\Controllers\TenantController;
use Cosiana\Admin\Controllers\TenantPortalController;
use Cosiana\Admin\Controllers\UnitController;
use Cosiana\Admin\Controllers\VnpayController;
use Cosiana\Core\Database\TransactionManager;
use Cosiana\Core\Events\EventDispatcherInterface;
use Cosiana\Core\Events\SyncEventDispatcher;
use Cosiana\Core\Logging\Logger;
use Cosiana\Core\ServiceProvider;
use Cosiana\Domain\Policies\ContractPolicy;
use Cosiana\Domain\Policies\PaymentPolicy;
use Cosiana\Domain\Policies\UnitAvailabilityPolicy;
use Cosiana\Export\ContractSettlementExport;
use Cosiana\Export\FinancialReportExport;
use Cosiana\Export\VnpayReconciliationExport;
use Cosiana\Gateway\VnpayConfig;
use Cosiana\Gateway\VnpayGateway;
use Cosiana\Repositories\AuditLogRepository;
use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Repositories\LedgerRepository;
use Cosiana\Repositories\PaymentRepository;
use Cosiana\Repositories\PropertyRepository;
use Cosiana\Repositories\RefundRepository;
use Cosiana\Repositories\ReminderLogRepository;
use Cosiana\Repositories\ReservationRepository;
use Cosiana\Repositories\RoomTypeRepository;
use Cosiana\Repositories\TenantRepository;
use Cosiana\Repositories\TransferRepository;
use Cosiana\Repositories\UnitRepository;
use Cosiana\Repositories\VnpayTransactionRepository;
use Cosiana\Services\AuditLogService;
use Cosiana\Services\BookingService;
use Cosiana\Services\ContractService;
use Cosiana\Services\InvoiceService;
use Cosiana\Services\LedgerService;
use Cosiana\Services\NotificationService;
use Cosiana\Services\PaymentService;
use Cosiana\Services\PropertyService;
use Cosiana\Services\ReservationService;
use Cosiana\Services\RoomTypeService;
use Cosiana\Services\TenantService;
use Cosiana\Services\TransferService;
use Cosiana\Services\UnitService;
use Cosiana\UseCases\ContractLifecycleManager;
use Cosiana\UseCases\BookingManager;
use Cosiana\UseCases\InvoiceGenerator;
use Cosiana\UseCases\LedgerManager;
use Cosiana\UseCases\PaymentVerifierManager;
use Cosiana\UseCases\QuickPayManager;
use Cosiana\UseCases\RefundManager;
use Cosiana\UseCases\PropertyManager;
use Cosiana\UseCases\ReservationManager;
use Cosiana\UseCases\RoomTypeManager;
use Cosiana\UseCases\TenantManager;
use Cosiana\UseCases\UnitManager;

class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->registerRepositories();
        $this->registerServices();
        $this->registerInfrastructure();
        $this->registerUseCases();
        $this->registerControllers();
    }

    public function boot(): void
    {
    }

    private function registerRepositories(): void
    {
        $dbConfig = require dirname(__DIR__, 2) . '/config/database.php';
        $prefix = $dbConfig['prefix'];

        $repos = [
            PropertyRepository::class,
            TenantRepository::class,
            RoomTypeRepository::class,
            UnitRepository::class,
            ReservationRepository::class,
            ContractRepository::class,
            InvoiceRepository::class,
            PaymentRepository::class,
            LedgerRepository::class,
            TransferRepository::class,
            AuditLogRepository::class,
            ReminderLogRepository::class,
            VnpayTransactionRepository::class,
            RefundRepository::class,
        ];

        foreach ($repos as $repoClass) {
            $this->container->singleton($repoClass, function ($c) use ($repoClass, $prefix) {
                return new $repoClass($c->make('wpdb'), $prefix);
            });
        }
    }

    private function registerServices(): void
    {
        $this->container->singleton(AuditLogService::class, function ($c) {
            return new AuditLogService(
                $c->make(AuditLogRepository::class),
                $c->make(Logger::class)
            );
        });

        $this->container->singleton(PropertyService::class, function ($c) {
            return new PropertyService(
                $c->make(PropertyRepository::class),
                $c->make(AuditLogService::class)
            );
        });

        $this->container->singleton(TenantService::class, function ($c) {
            return new TenantService(
                $c->make(TenantRepository::class),
                $c->make(AuditLogService::class)
            );
        });

        $this->container->singleton(RoomTypeService::class, function ($c) {
            return new RoomTypeService(
                $c->make(RoomTypeRepository::class),
                $c->make(PropertyRepository::class),
                $c->make(AuditLogService::class)
            );
        });

        $this->container->singleton(UnitService::class, function ($c) {
            return new UnitService(
                $c->make(UnitRepository::class),
                $c->make(RoomTypeRepository::class),
                $c->make(AuditLogService::class)
            );
        });

        $this->container->singleton(ReservationService::class, function ($c) {
            return new ReservationService(
                $c->make(ReservationRepository::class),
                $c->make(UnitRepository::class),
                $c->make(TenantRepository::class),
                $c->make(AuditLogService::class)
            );
        });

        $this->container->singleton(ContractService::class, function ($c) {
            return new ContractService(
                $c->make(ContractRepository::class),
                $c->make(UnitRepository::class),
                $c->make(TenantRepository::class),
                $c->make(AuditLogService::class)
            );
        });

        $this->container->singleton(InvoiceService::class, function ($c) {
            return new InvoiceService(
                $c->make(InvoiceRepository::class),
                $c->make(ContractRepository::class),
                $c->make(AuditLogService::class)
            );
        });

        $this->container->singleton(LedgerService::class, function ($c) {
            return new LedgerService(
                $c->make(LedgerRepository::class),
                $c->make(AuditLogService::class)
            );
        });

        $this->container->singleton(PaymentService::class, function ($c) {
            return new PaymentService(
                $c->make(PaymentRepository::class),
                $c->make(InvoiceRepository::class),
                $c->make(LedgerService::class),
                $c->make(AuditLogService::class)
            );
        });

        $this->container->singleton(TransferService::class, function ($c) {
            return new TransferService(
                $c->make(TransferRepository::class),
                $c->make(ContractRepository::class),
                $c->make(UnitRepository::class),
                $c->make(LedgerService::class),
                $c->make(InvoiceService::class),
                $c->make(AuditLogService::class)
            );
        });

        $this->container->singleton(BookingService::class, function ($c) {
            return new BookingService(
                $c->make(ContractService::class),
                $c->make(InvoiceService::class),
                $c->make(ContractRepository::class),
                $c->make(AuditLogService::class),
            );
        });

        $this->container->singleton(NotificationService::class, function ($c) {
            return new NotificationService(
                $c->make(Logger::class),
            );
        });

        $this->container->singleton(VnpayGateway::class, function ($c) {
            return new VnpayGateway(
                $c->make(VnpayConfig::class),
                $c->make(VnpayTransactionRepository::class),
                $c->make(PaymentService::class),
                $c->make(PaymentVerifierManager::class),
                $c->make(InvoiceRepository::class),
                $c->make(AuditLogService::class),
                $c->make(Logger::class),
                $c->make(PaymentRepository::class),
                $c->make(RefundRepository::class),
            );
        });
    }

    private function registerInfrastructure(): void
    {
        // Event dispatcher
        $this->container->singleton(EventDispatcherInterface::class, function ($c) {
            return new SyncEventDispatcher(
                $c->make(TransactionManager::class),
            );
        });

        // VNPay config (reads from wp-config.php constants)
        $this->container->singleton(VnpayConfig::class, function () {
            return VnpayConfig::fromConstants();
        });

        // Domain policies
        $this->container->singleton(ContractPolicy::class, function () {
            return new ContractPolicy();
        });

        $this->container->singleton(PaymentPolicy::class, function () {
            return new PaymentPolicy();
        });

        $this->container->singleton(UnitAvailabilityPolicy::class, function ($c) {
            return new UnitAvailabilityPolicy(
                $c->make(ContractRepository::class),
            );
        });
    }

    private function registerUseCases(): void
    {
        // Simple CRUD managers
        $simpleManagers = [
            PropertyManager::class    => PropertyService::class,
            TenantManager::class      => TenantService::class,
            RoomTypeManager::class    => RoomTypeService::class,
            UnitManager::class        => UnitService::class,
            ReservationManager::class => ReservationService::class,
            LedgerManager::class      => LedgerService::class,
        ];

        foreach ($simpleManagers as $managerClass => $serviceClass) {
            $this->container->singleton($managerClass, function ($c) use ($managerClass, $serviceClass) {
                return new $managerClass(
                    $c->make(TransactionManager::class),
                    $c->make(AuditLogService::class),
                    $c->make($serviceClass),
                );
            });
        }

        // Complex managers with extra dependencies
        $this->container->singleton(ContractLifecycleManager::class, function ($c) {
            return new ContractLifecycleManager(
                $c->make(TransactionManager::class),
                $c->make(AuditLogService::class),
                $c->make(ContractService::class),
                $c->make(TransferService::class),
                $c->make(InvoiceService::class),
                $c->make(UnitRepository::class),
                $c->make(ContractPolicy::class),
                $c->make(UnitAvailabilityPolicy::class),
                $c->make(EventDispatcherInterface::class),
            );
        });

        $this->container->singleton(PaymentVerifierManager::class, function ($c) {
            return new PaymentVerifierManager(
                $c->make(TransactionManager::class),
                $c->make(AuditLogService::class),
                $c->make(PaymentService::class),
                $c->make(PaymentPolicy::class),
                $c->make(EventDispatcherInterface::class),
                $c->make(InvoiceRepository::class),
                $c->make(ContractService::class),
                $c->make(BookingService::class),
                $c->make(ContractPolicy::class),
            );
        });

        $this->container->singleton(QuickPayManager::class, function ($c) {
            return new QuickPayManager(
                $c->make(TransactionManager::class),
                $c->make(AuditLogService::class),
                $c->make(PaymentService::class),
                $c->make(PaymentVerifierManager::class),
                $c->make(InvoiceRepository::class),
            );
        });

        $this->container->singleton(RefundManager::class, function ($c) {
            return new RefundManager(
                $c->make(TransactionManager::class),
                $c->make(AuditLogService::class),
                $c->make(ContractService::class),
                $c->make(LedgerService::class),
                $c->make(RefundRepository::class),
                $c->make(VnpayGateway::class),
            );
        });

        $this->container->singleton(InvoiceGenerator::class, function ($c) {
            return new InvoiceGenerator(
                $c->make(TransactionManager::class),
                $c->make(AuditLogService::class),
                $c->make(InvoiceService::class),
                $c->make(InvoiceRepository::class),
                $c->make(EventDispatcherInterface::class),
            );
        });

        $this->container->singleton(BookingManager::class, function ($c) {
            return new BookingManager(
                $c->make(TransactionManager::class),
                $c->make(AuditLogService::class),
                $c->make(BookingService::class),
                $c->make(ContractRepository::class),
                $c->make(EventDispatcherInterface::class),
            );
        });
    }

    private function registerControllers(): void
    {
        $this->container->singleton(DashboardController::class, function ($c) {
            return new DashboardController(
                $c->make(UnitRepository::class),
                $c->make(ContractRepository::class),
                $c->make(InvoiceRepository::class),
                $c->make(PaymentRepository::class),
                $c->make(PropertyRepository::class)
            );
        });

        $this->container->singleton(PropertyController::class, function ($c) {
            return new PropertyController(
                $c->make(PropertyService::class),
                $c->make(PropertyManager::class),
                $c->make(PropertyRepository::class)
            );
        });

        $this->container->singleton(TenantController::class, function ($c) {
            return new TenantController(
                $c->make(TenantService::class),
                $c->make(TenantManager::class),
                $c->make(TenantRepository::class)
            );
        });

        $this->container->singleton(RoomTypeController::class, function ($c) {
            return new RoomTypeController(
                $c->make(RoomTypeService::class),
                $c->make(RoomTypeManager::class),
                $c->make(RoomTypeRepository::class),
                $c->make(PropertyRepository::class)
            );
        });

        $this->container->singleton(UnitController::class, function ($c) {
            return new UnitController(
                $c->make(UnitService::class),
                $c->make(UnitManager::class),
                $c->make(UnitRepository::class),
                $c->make(RoomTypeRepository::class),
                $c->make(PropertyRepository::class)
            );
        });

        $this->container->singleton(ReservationController::class, function ($c) {
            return new ReservationController(
                $c->make(ReservationService::class),
                $c->make(ReservationManager::class),
                $c->make(ReservationRepository::class),
                $c->make(UnitRepository::class),
                $c->make(TenantRepository::class)
            );
        });

        $this->container->singleton(LedgerController::class, function ($c) {
            return new LedgerController(
                $c->make(LedgerRepository::class)
            );
        });

        $this->container->singleton(ContractController::class, function ($c) {
            return new ContractController(
                $c->make(ContractService::class),
                $c->make(ContractLifecycleManager::class),
                $c->make(ContractRepository::class),
                $c->make(UnitRepository::class),
                $c->make(TenantRepository::class),
                $c->make(TransferRepository::class),
                $c->make(RoomTypeRepository::class),
                $c->make(InvoiceRepository::class),
                $c->make(PaymentRepository::class),
                $c->make(LedgerService::class),
                $c->make(RefundManager::class),
                $c->make(RefundRepository::class),
                $c->make(AuditLogService::class),
            );
        });

        $this->container->singleton(InvoiceController::class, function ($c) {
            return new InvoiceController(
                $c->make(InvoiceService::class),
                $c->make(InvoiceGenerator::class),
                $c->make(InvoiceRepository::class),
                $c->make(ContractRepository::class),
                $c->make(QuickPayManager::class),
            );
        });

        $this->container->singleton(PaymentController::class, function ($c) {
            return new PaymentController(
                $c->make(PaymentService::class),
                $c->make(PaymentVerifierManager::class),
                $c->make(PaymentRepository::class),
                $c->make(InvoiceRepository::class)
            );
        });

        $this->container->singleton(AuditLogController::class, function ($c) {
            return new AuditLogController(
                $c->make(AuditLogService::class),
                $c->make(AuditLogRepository::class)
            );
        });

        $this->container->singleton(BookingCalendarController::class, function ($c) {
            return new BookingCalendarController(
                $c->make(BookingManager::class),
                $c->make(UnitRepository::class),
                $c->make(ContractRepository::class),
                $c->make(PropertyRepository::class),
                $c->make(TenantRepository::class),
                $c->make(InvoiceRepository::class),
                $c->make(TenantService::class),
            );
        });

        // Dev-only controller (no dependencies)
        $this->container->singleton(SeederController::class, function () {
            return new SeederController();
        });

        $this->container->singleton(SettingsController::class, function () {
            return new SettingsController();
        });

        $this->container->singleton(VnpayController::class, function ($c) {
            return new VnpayController(
                $c->make(VnpayGateway::class),
            );
        });

        $this->container->singleton(TenantPortalController::class, function ($c) {
            return new TenantPortalController(
                $c->make(TenantRepository::class),
                $c->make(ContractRepository::class),
                $c->make(InvoiceRepository::class),
                $c->make(VnpayGateway::class),
            );
        });

        // Export services
        $this->container->singleton(ContractSettlementExport::class, function ($c) {
            return new ContractSettlementExport(
                $c->make(ContractRepository::class),
                $c->make(InvoiceRepository::class),
                $c->make(PaymentRepository::class),
                $c->make(RefundRepository::class),
                $c->make(TransferRepository::class),
                $c->make(TenantRepository::class),
                $c->make(UnitRepository::class),
                $c->make(RoomTypeRepository::class),
                $c->make(PropertyRepository::class),
            );
        });

        $this->container->singleton(FinancialReportExport::class, function ($c) {
            return new FinancialReportExport(
                $c->make(ContractRepository::class),
                $c->make(InvoiceRepository::class),
                $c->make(PaymentRepository::class),
                $c->make(RefundRepository::class),
                $c->make(PropertyRepository::class),
            );
        });

        $this->container->singleton(VnpayReconciliationExport::class, function ($c) {
            return new VnpayReconciliationExport(
                $c->make(VnpayTransactionRepository::class),
                $c->make(PaymentRepository::class),
                $c->make(InvoiceRepository::class),
                $c->make(ContractRepository::class),
            );
        });

        $this->container->singleton(ExportController::class, function ($c) {
            return new ExportController(
                $c->make(ContractSettlementExport::class),
                $c->make(FinancialReportExport::class),
                $c->make(VnpayReconciliationExport::class),
                $c->make(PropertyRepository::class),
            );
        });
    }
}
