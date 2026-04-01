<?php

declare(strict_types=1);

namespace Cosiana\Providers;

use Cosiana\Core\Logging\Logger;
use Cosiana\Core\ServiceProvider;
use Cosiana\Cron\ContractExpiryJob;
use Cosiana\Cron\CronScheduler;
use Cosiana\Cron\ExpireHoldingJob;
use Cosiana\Cron\ExpireVnpayTransactionsJob;
use Cosiana\Cron\InvoiceDueReminderJob;
use Cosiana\Cron\MarkOverdueJob;
use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Repositories\ReminderLogRepository;
use Cosiana\Repositories\ReservationRepository;
use Cosiana\Repositories\VnpayTransactionRepository;
use Cosiana\UseCases\ContractLifecycleManager;
use Cosiana\UseCases\InvoiceGenerator;
use Cosiana\Services\AuditLogService;
use Cosiana\Services\NotificationService;

class EventServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(CronScheduler::class, function () {
            return new CronScheduler();
        });
    }

    public function boot(): void
    {
        $this->registerCronJobs();
    }

    /**
     * Register WP-Cron scheduled jobs.
     *
     * Event listeners for ContractCreated, ContractTerminated, ContractExpired,
     * PaymentVerified, and InvoiceOverdue are dispatched via the EventDispatcher
     * but their side effects (ledger entries) are already
     * handled in the service layer. Listeners can be added here in the future
     * for cross-cutting concerns like email notifications or webhooks.
     */
    private function registerCronJobs(): void
    {
        /** @var CronScheduler $cron */
        $cron = $this->container->make(CronScheduler::class);

        // Expire active contracts past their end_date — daily
        $cron->register('cosiana_rental_expire_contracts', function () {
            $job = new ContractExpiryJob(
                $this->container->make(ContractRepository::class),
                $this->container->make(ContractLifecycleManager::class),
                $this->container->make(Logger::class),
            );
            $job();
        }, 'daily');

        // Mark overdue invoices — daily
        $cron->register('cosiana_rental_mark_overdue', function () {
            $job = new MarkOverdueJob(
                $this->container->make(InvoiceGenerator::class),
                $this->container->make(Logger::class),
            );
            $job();
        }, 'daily');

        // Expire pending reservation holdings — hourly
        $cron->register('cosiana_rental_expire_holdings', function () {
            $job = new ExpireHoldingJob(
                $this->container->make(ReservationRepository::class),
                $this->container->make(Logger::class),
            );
            $job();
        }, 'hourly');

        // Send invoice due date reminders — daily
        $cron->register('cosiana_rental_invoice_due_reminder', function () {
            $job = new InvoiceDueReminderJob(
                $this->container->make(InvoiceRepository::class),
                $this->container->make(ReminderLogRepository::class),
                $this->container->make(NotificationService::class),
                $this->container->make(AuditLogService::class),
                $this->container->make(Logger::class),
            );
            $job();
        }, 'daily');

        // Expire pending VNPay transactions past their expiry time — hourly
        $cron->register('cosiana_rental_expire_vnpay_txn', function () {
            $job = new ExpireVnpayTransactionsJob(
                $this->container->make(VnpayTransactionRepository::class),
                $this->container->make(Logger::class),
            );
            $job();
        }, 'hourly');

        // Attach all cron action hooks
        $cron->hookAll();
    }
}
