<?php

declare(strict_types=1);

namespace Cosiana\UseCases;

use Cosiana\Services\PropertyService;

class PropertyManager extends UseCase
{
    public function __construct(
        \Cosiana\Core\Database\TransactionManager $tx,
        \Cosiana\Services\AuditLogService $audit,
        private readonly PropertyService $service,
    ) {
        parent::__construct($tx, $audit);
    }

    /**
     * @param array<string, mixed> $data
     * @return int The new property ID.
     */
    public function create(array $data): int
    {
        $id = $this->service->create($data);

        $this->auditWrite('created', 'property', $id, null, $data);

        return $id;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $this->service->update($id, $data);

        $this->auditWrite('updated', 'property', $id, null, $data);
    }

    public function delete(int $id): void
    {
        $this->service->delete($id);
    }
}
