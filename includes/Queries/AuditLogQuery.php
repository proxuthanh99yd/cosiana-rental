<?php

declare(strict_types=1);

namespace Cosiana\Queries;

use Cosiana\Repositories\AuditLogRepository;

class AuditLogQuery extends AbstractQuery
{
    public function __construct(AuditLogRepository $repository)
    {
        parent::__construct($repository);
    }

    /**
     * Find all audit entries for a specific entity.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByEntity(string $entity, int $entityId): array
    {
        /** @var AuditLogRepository $repo */
        $repo = $this->repository;

        return $repo->findByEntity($entity, $entityId);
    }
}
