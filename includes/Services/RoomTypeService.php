<?php

declare(strict_types=1);

namespace Cosiana\Services;

use Cosiana\Core\Validation\Rules\InArrayRule;
use Cosiana\Core\Validation\Rules\NumericRule;
use Cosiana\Core\Validation\Rules\RequiredRule;
use Cosiana\Core\Validation\Validator;
use Cosiana\Repositories\PropertyRepository;
use Cosiana\Repositories\RoomTypeRepository;

class RoomTypeService
{
    public function __construct(
        private readonly RoomTypeRepository $repository,
        private readonly PropertyRepository $propertyRepo,
        private readonly AuditLogService $audit
    ) {
    }

    /**
     * Create a new room type.
     *
     * @param array<string, mixed> $data
     * @return int The new room type ID.
     */
    public function create(array $data): int
    {
        $validated = $this->validate($data);

        $this->ensurePropertyExists((int) $validated['property_id']);

        $validated['created_at'] = wp_date('Y-m-d H:i:s');

        $id = $this->repository->insert($validated);

        $this->audit->log('created', 'room_type', $id, null, $validated);

        return $id;
    }

    /**
     * Update an existing room type.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $before = $this->repository->findOrFail($id);

        $validated = $this->validate($data);

        $this->ensurePropertyExists((int) $validated['property_id']);

        $validated['updated_at'] = wp_date('Y-m-d H:i:s');

        $this->repository->update($id, $validated);

        $this->audit->log('updated', 'room_type', $id, $before, $validated);
    }

    /**
     * Delete a room type.
     *
     * // TODO: Check no units reference this room type (UnitRepository FK check).
     */
    public function delete(int $id): void
    {
        $before = $this->repository->findOrFail($id);

        $this->repository->delete($id);

        $this->audit->log('deleted', 'room_type', $id, $before);
    }

    /**
     * Validate room type data.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        $validator = new Validator([
            'name'        => [new RequiredRule()],
            'property_id' => [new RequiredRule()],
            'base_price'  => [new RequiredRule(), new NumericRule(min: 1)],
            'price_type'  => [new RequiredRule(), new InArrayRule(['monthly', 'daily'])],
        ]);

        return $validator->validate($data);
    }

    /**
     * Ensure the referenced property exists.
     *
     * @throws \InvalidArgumentException
     */
    private function ensurePropertyExists(int $propertyId): void
    {
        if (!$this->propertyRepo->exists($propertyId)) {
            throw new \InvalidArgumentException('The selected property does not exist.');
        }
    }
}
