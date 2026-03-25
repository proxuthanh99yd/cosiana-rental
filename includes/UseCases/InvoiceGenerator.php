<?php

declare(strict_types=1);

namespace Cosiana\UseCases;

use Cosiana\Core\Events\EventDispatcherInterface;
use Cosiana\Events\InvoiceOverdue;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Services\InvoiceService;

class InvoiceGenerator extends UseCase
{
    public function __construct(
        \Cosiana\Core\Database\TransactionManager $tx,
        \Cosiana\Services\AuditLogService $audit,
        private readonly InvoiceService $service,
        private readonly InvoiceRepository $invoiceRepo,
        private readonly EventDispatcherInterface $events,
    ) {
        parent::__construct($tx, $audit);
    }

    /**
     * Create a new invoice.
     *
     * @param array<string, mixed> $data
     * @return int The new invoice ID.
     */
    public function create(array $data): int
    {
        return $this->transactional(function () use ($data): int {
            $id = $this->service->create($data);

            $this->auditWrite('created', 'invoice', $id, null, $data);

            return $id;
        });
    }

    /**
     * Update an existing invoice.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $this->transactional(function () use ($id, $data): void {
            $this->service->update($id, $data);

            $this->auditWrite('updated', 'invoice', $id, null, $data);
        });
    }

    /**
     * Mark all overdue invoices and dispatch events.
     *
     * @return int Count of invoices marked overdue.
     */
    public function markOverdue(): int
    {
        $overdue = $this->invoiceRepo->findOverdue();
        $count = 0;

        foreach ($overdue as $invoice) {
            $invoiceId = (int) $invoice['id'];

            $this->invoiceRepo->update($invoiceId, [
                'status'     => 'overdue',
                'updated_at' => wp_date('Y-m-d H:i:s'),
            ]);

            $this->events->dispatchAfterCommit(
                new InvoiceOverdue($invoiceId, (int) $invoice['contract_id']),
            );

            $count++;
        }

        return $count;
    }

    /**
     * Delete an invoice.
     */
    public function delete(int $id): void
    {
        $this->service->delete($id);
    }
}
