<?php

declare(strict_types=1);

namespace Cosiana\Repositories;

use Cosiana\Core\Database\AbstractRepository;

class ReminderLogRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'reminder_logs';
    }

    /**
     * Check if a reminder has already been sent for this invoice + day threshold.
     */
    public function hasBeenSent(int $invoiceId, int $daysBefore): bool
    {
        $query = $this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table} WHERE invoice_id = %d AND days_before = %d AND status = 'sent'",
            $invoiceId,
            $daysBefore,
        );

        return (int) $this->wpdb->get_var($query) > 0;
    }

    /**
     * Record that a reminder was sent (or failed).
     */
    public function logSent(int $invoiceId, int $daysBefore, string $status = 'sent'): void
    {
        $this->insert([
            'invoice_id'  => $invoiceId,
            'days_before' => $daysBefore,
            'sent_at'     => wp_date('Y-m-d H:i:s'),
            'status'      => $status,
        ]);
    }
}
