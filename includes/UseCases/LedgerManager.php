<?php

declare(strict_types=1);

namespace Cosiana\UseCases;

use Cosiana\Services\LedgerService;

class LedgerManager extends UseCase
{
    public function __construct(
        \Cosiana\Core\Database\TransactionManager $tx,
        \Cosiana\Services\AuditLogService $audit,
        private readonly LedgerService $service,
    ) {
        parent::__construct($tx, $audit);
    }

    /**
     * Append a new ledger entry (append-only).
     *
     * @return int The new ledger entry ID.
     */
    public function appendEntry(
        string $entityType,
        int $entityId,
        string $entryType,
        int $amount,
        ?string $description = null,
    ): int {
        $id = $this->service->appendEntry($entityType, $entityId, $entryType, $amount, $description);

        $this->auditWrite('ledger_entry_created', 'ledger', $id);

        return $id;
    }
}
