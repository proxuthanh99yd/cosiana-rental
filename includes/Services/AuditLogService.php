<?php

declare(strict_types=1);

namespace Cosiana\Services;

use Cosiana\Core\Logging\Logger;
use Cosiana\Repositories\AuditLogRepository;

class AuditLogService
{
    public function __construct(
        private readonly AuditLogRepository $repository,
        private readonly Logger $logger
    ) {
    }

    /**
     * Log an audit event to the database and logger.
     *
     * @param array<string, mixed>|null $before Entity state before mutation
     * @param array<string, mixed>|null $after  Entity state after mutation / metadata
     */
    public function log(
        string $action,
        string $entityType,
        int    $entityId,
        ?array $before = null,
        ?array $after = null,
    ): void {
        $userId = get_current_user_id();

        $this->repository->insert([
            'action'      => $action,
            'entity'      => $entityType,
            'entity_id'   => $entityId,
            'before_data' => $before !== null ? wp_json_encode($before) : null,
            'after_data'  => $after !== null ? wp_json_encode($after) : null,
            'user_id'     => $userId ?: null,
            'created_at'  => wp_date('Y-m-d H:i:s'),
        ]);

        $this->logger->info(sprintf(
            'AUDIT: user=%d action=%s entity=%s:%d',
            $userId,
            $action,
            $entityType,
            $entityId
        ), $after ?? []);
    }

    /**
     * Find all audit log entries for a specific entity.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByEntity(string $entity, int $entityId): array
    {
        return $this->repository->findByEntity($entity, $entityId);
    }

    /**
     * Find audit log entries for multiple entity-type/ID groups.
     *
     * @param array<int, array{entity: string, ids: int[]}> $entityGroups
     * @return array<int, array<string, mixed>>
     */
    public function findByMultipleEntities(array $entityGroups, int $limit = 50): array
    {
        return $this->repository->findByMultipleEntities($entityGroups, $limit);
    }
}
