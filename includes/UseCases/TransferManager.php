<?php

declare(strict_types=1);

namespace Cosiana\UseCases;

use Cosiana\Domain\Policies\UnitAvailabilityPolicy;
use Cosiana\Services\TransferService;

class TransferManager extends UseCase
{
    public function __construct(
        \Cosiana\Core\Database\TransactionManager $tx,
        \Cosiana\Services\AuditLogService $audit,
        private readonly TransferService $service,
        private readonly UnitAvailabilityPolicy $availabilityPolicy,
    ) {
        parent::__construct($tx, $audit);
    }

    /**
     * Create a new unit transfer and apply all side-effects.
     *
     * @param array<string, mixed> $data
     * @return int The new transfer ID.
     */
    public function create(array $data): int
    {
        return $this->transactional(function () use ($data): int {
            $id = $this->service->create($data);

            $this->auditWrite('created', 'transfer', $id, null, $data);

            return $id;
        });
    }
}
