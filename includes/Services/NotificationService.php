<?php

declare(strict_types=1);

namespace Cosiana\Services;

use Cosiana\Core\Logging\Logger;

class NotificationService
{
    /** @var string Option key for plugin notification settings */
    private const OPTION_KEY = 'cosiana_rental_settings';

    public function __construct(
        private readonly Logger $logger,
    ) {
    }

    /**
     * Send an invoice due date reminder email to the tenant.
     *
     * @param array<string, mixed> $invoice  Invoice row with contract_no, tenant_name, tenant_email
     * @param int                  $daysBefore Number of days before due date
     */
    public function sendInvoiceDueReminder(array $invoice, int $daysBefore): bool
    {
        $email = $invoice['tenant_email'] ?? '';

        if (empty($email) || !is_email($email)) {
            $this->logger->info('notification.skip_no_email', [
                'invoice_id' => $invoice['id'] ?? 0,
                'reason'     => 'Tenant has no valid email',
            ]);
            return false;
        }

        $settings = $this->getSettings();

        // Build subject with token replacement
        $subject = str_replace(
            ['{invoice_no}', '{days_before}'],
            [$invoice['invoice_no'] ?? '', (string) $daysBefore],
            $settings['reminder_email_subject'],
        );

        // Build HTML body from template
        $templateVars = [
            'tenantName'  => $invoice['tenant_name'] ?? '',
            'invoiceNo'   => $invoice['invoice_no'] ?? '',
            'contractNo'  => $invoice['contract_no'] ?? '',
            'dueDate'     => $invoice['due_date'] ?? '',
            'amount'      => (int) ($invoice['total_amount'] ?? 0),
            'paidAmount'  => (int) ($invoice['paid_amount'] ?? 0),
            'daysBefore'  => $daysBefore,
        ];

        $body = $this->renderTemplate('emails/invoice-due-reminder', $templateVars);

        // Set from name
        $fromName = $settings['reminder_email_from_name'];
        add_filter('wp_mail_content_type', [$this, 'setHtmlContentType']);
        add_filter('wp_mail_from_name', function () use ($fromName) {
            return $fromName;
        });

        $sent = wp_mail($email, $subject, $body);

        // Clean up filters
        remove_filter('wp_mail_content_type', [$this, 'setHtmlContentType']);

        if ($sent) {
            $this->logger->info('notification.reminder_sent', [
                'invoice_id'  => $invoice['id'] ?? 0,
                'tenant_email' => $email,
                'days_before' => $daysBefore,
            ]);
        } else {
            $this->logger->error('notification.reminder_failed', [
                'invoice_id'  => $invoice['id'] ?? 0,
                'tenant_email' => $email,
                'days_before' => $daysBefore,
            ]);
        }

        return $sent;
    }

    /**
     * Filter callback for wp_mail HTML content type.
     */
    public function setHtmlContentType(): string
    {
        return 'text/html';
    }

    /**
     * Get notification settings with defaults.
     *
     * @return array<string, mixed>
     */
    public function getSettings(): array
    {
        $saved = get_option(self::OPTION_KEY, []);

        if (!is_array($saved)) {
            $saved = [];
        }

        return array_merge(self::getDefaults(), $saved);
    }

    /**
     * Default notification settings.
     *
     * @return array<string, mixed>
     */
    public static function getDefaults(): array
    {
        return [
            'reminder_days'            => '7,3,1',
            'reminder_email_enabled'   => true,
            'reminder_email_subject'   => 'Nhắc nhở thanh toán hoá đơn {invoice_no}',
            'reminder_email_from_name' => 'Cosiana Rental',
        ];
    }

    /**
     * Render an email template with variables.
     *
     * @param array<string, mixed> $vars
     */
    private function renderTemplate(string $template, array $vars): string
    {
        extract($vars, EXTR_SKIP);

        ob_start();
        include COSIANA_RENTAL_DIR . 'templates/' . $template . '.php';

        return (string) ob_get_clean();
    }
}
