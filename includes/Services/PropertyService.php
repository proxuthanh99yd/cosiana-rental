<?php

declare(strict_types=1);

namespace Cosiana\Services;

use Cosiana\Core\Validation\Rules\RequiredRule;
use Cosiana\Core\Validation\Validator;
use Cosiana\Repositories\PropertyRepository;

class PropertyService
{
    public function __construct(
        private readonly PropertyRepository $repository,
        private readonly AuditLogService $audit
    ) {
    }

    /**
     * Create a new property.
     *
     * @param array<string, mixed> $data
     * @return int The new property ID.
     */
    public function create(array $data): int
    {
        $validated = $this->validate($data);

        $validated['created_at'] = wp_date('Y-m-d H:i:s');

        $id = $this->repository->insert($validated);

        $this->audit->log('created', 'property', $id, null, $validated);

        return $id;
    }

    /**
     * Update an existing property.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $before = $this->repository->findOrFail($id);

        $validated = $this->validate($data);

        $validated['updated_at'] = wp_date('Y-m-d H:i:s');

        $this->repository->update($id, $validated);

        $this->audit->log('updated', 'property', $id, $before, $validated);
    }

    /**
     * Delete a property.
     */
    public function delete(int $id): void
    {
        $before = $this->repository->findOrFail($id);

        $this->repository->delete($id);

        $this->audit->log('deleted', 'property', $id, $before);
    }

    /**
     * Validate property data.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        $validator = new Validator([
            'name'    => [new RequiredRule()],
            'address' => [],
        ]);

        return $validator->validate($data);
    }
}
