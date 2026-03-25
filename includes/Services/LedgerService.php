<?php

declare(strict_types=1);

namespace Cosiana\Services;

use Cosiana\Repositories\LedgerRepository;

class LedgerService
{
    private const ALLOWED_ENTRY_TYPES = ['debit', 'credit'];

    public function __construct(
        private readonly LedgerRepository $repository,
        private readonly AuditLogService $audit
    ) {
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
        ?string $description = null
    ): int {
        if (!in_array($entryType, self::ALLOWED_ENTRY_TYPES, true)) {
            throw new \InvalidArgumentException('Entry type must be debit or credit.');
        }

        if ($amount <= 0) {
            throw new \InvalidArgumentException('Ledger amount must be greater than zero.');
        }

        $data = [
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
            'entry_type'  => $entryType,
            'amount'      => $amount,
            'description' => $description,
            'created_at'  => wp_date('Y-m-d H:i:s'),
        ];

        $id = $this->repository->insert($data);

        $this->audit->log('ledger_entry_created', 'ledger', $id, null, $data);

        return $id;
    }

    /**
     * Get balance for a specific entity.
     *
     * Balance = SUM(credit amounts) - SUM(debit amounts).
     */
    public function getBalance(string $entityType, int $entityId): int
    {
        return $this->repository->getBalance($entityType, $entityId);
    }

    /**
     * Find all ledger entries for a specific entity.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByEntity(string $entityType, int $entityId): array
    {
        return $this->repository->findByEntity($entityType, $entityId);
    }

}
