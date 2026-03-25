<?php

declare(strict_types=1);

namespace Cosiana\Cron;

use Cosiana\Core\Logging\Logger;
use Cosiana\UseCases\InvoiceGenerator;

class MarkOverdueJob
{
    public function __construct(
        private readonly InvoiceGenerator $invoiceGenerator,
        private readonly Logger $logger,
    ) {
    }

    /**
     * Mark all overdue invoices and dispatch events.
     */
    public function __invoke(): void
    {
        try {
            $count = $this->invoiceGenerator->markOverdue();

            if ($count > 0) {
                $this->logger->info('cron.invoices_marked_overdue', [
                    'count' => $count,
                ]);
            }
        } catch (\Throwable $e) {
            $this->logger->error('cron.mark_overdue_failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
