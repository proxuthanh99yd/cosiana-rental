<?php

declare(strict_types=1);

namespace Cosiana\Providers;

use Cosiana\Core\Logging\Logger;
use Cosiana\Core\ServiceProvider;
use Cosiana\Cron\ContractExpiryJob;
use Cosiana\Cron\CronScheduler;
use Cosiana\Cron\ExpireHoldingJob;
use Cosiana\Cron\MarkOverdueJob;
use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\ReservationRepository;
use Cosiana\Repositories\UnitRepository;
use Cosiana\UseCases\ContractLifecycleManager;
use Cosiana\UseCases\InvoiceGenerator;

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
     * but their side effects (unit status changes, ledger entries) are already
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
                $this->container->make(UnitRepository::class),
                $this->container->make(Logger::class),
            );
            $job();
        }, 'hourly');

        // Attach all cron action hooks
        $cron->hookAll();
    }
}
