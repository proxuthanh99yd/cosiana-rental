<?php

declare(strict_types=1);

namespace Cosiana\Cron;

use Cosiana\Core\Logging\Logger;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Repositories\ReminderLogRepository;
use Cosiana\Services\AuditLogService;
use Cosiana\Services\NotificationService;

class InvoiceDueReminderJob
{
    public function __construct(
        private readonly InvoiceRepository $invoiceRepo,
        private readonly ReminderLogRepository $reminderLogRepo,
        private readonly NotificationService $notificationService,
        private readonly AuditLogService $auditLogService,
        private readonly Logger $logger,
    ) {
    }

    /**
     * Send reminder emails for invoices approaching their due date.
     */
    public function __invoke(): void
    {
        try {
            $settings = $this->notificationService->getSettings();

            if (empty($settings['reminder_email_enabled'])) {
                return;
            }

            $reminderDays = $this->parseReminderDays($settings['reminder_days'] ?? '');

            if (empty($reminderDays)) {
                return;
            }

            $totalSent = 0;
            $totalSkipped = 0;
            $totalFailed = 0;

            foreach ($reminderDays as $days) {
                $invoices = $this->invoiceRepo->findDueInDays($days);

                foreach ($invoices as $invoice) {
                    $invoiceId = (int) $invoice['id'];

                    // Skip if already sent for this threshold
                    if ($this->reminderLogRepo->hasBeenSent($invoiceId, $days)) {
                        $totalSkipped++;
                        continue;
                    }

                    $sent = $this->notificationService->sendInvoiceDueReminder($invoice, $days);

                    if ($sent) {
                        $this->reminderLogRepo->logSent($invoiceId, $days, 'sent');
                        $this->auditLogService->log(
                            'reminder_sent',
                            'invoice',
                            $invoiceId,
                            null,
                            [
                                'days_before'   => $days,
                                'tenant_email'  => $invoice['tenant_email'] ?? '',
                            ],
                        );
                        $totalSent++;
                    } else {
                        $this->reminderLogRepo->logSent($invoiceId, $days, 'failed');
                        $totalFailed++;
                    }
                }
            }

            if ($totalSent > 0 || $totalFailed > 0) {
                $this->logger->info('cron.invoice_due_reminders', [
                    'sent'    => $totalSent,
                    'skipped' => $totalSkipped,
                    'failed'  => $totalFailed,
                ]);
            }
        } catch (\Throwable $e) {
            $this->logger->error('cron.invoice_due_reminder_failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Parse comma-separated reminder days string into sorted int array.
     *
     * @return int[]
     */
    private function parseReminderDays(string $input): array
    {
        if (trim($input) === '') {
            return [];
        }

        $days = array_map('intval', explode(',', $input));
        $days = array_filter($days, fn(int $d) => $d >= 0);
        $days = array_unique($days);
        rsort($days); // Process largest first (7, 3, 1)

        return array_values($days);
    }
}
