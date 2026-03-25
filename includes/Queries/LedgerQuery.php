<?php

declare(strict_types=1);

namespace Cosiana\Queries;

use Cosiana\Repositories\LedgerRepository;

class LedgerQuery extends AbstractQuery
{
    public function __construct(LedgerRepository $repository)
    {
        parent::__construct($repository);
    }

    /**
     * Find all ledger entries for a specific entity.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByEntity(string $entityType, int $entityId): array
    {
        /** @var LedgerRepository $repo */
        $repo = $this->repository;

        return $repo->findByEntity($entityType, $entityId);
    }
}
