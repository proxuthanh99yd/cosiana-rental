<?php

declare(strict_types=1);

namespace Cosiana\UseCases;

use Cosiana\Core\Database\TransactionManager;
use Cosiana\Services\AuditLogService;

abstract class UseCase
{
    public function __construct(
        protected readonly TransactionManager $tx,
        protected readonly AuditLogService    $audit,
    ) {
    }

    /**
     * Run a callback inside a database transaction.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    protected function transactional(callable $callback): mixed
    {
        return $this->tx->transaction($callback);
    }

    /**
     * Record an audit log entry with optional before/after snapshots.
     *
     * @param array<string, mixed>|null $before Snapshot before mutation
     * @param array<string, mixed>|null $after  Snapshot after mutation
     */
    protected function auditWrite(
        string $action,
        string $entity,
        int    $entityId,
        ?array $before = null,
        ?array $after = null,
    ): void {
        $this->audit->log($action, $entity, $entityId, $before, $after);
    }
}
