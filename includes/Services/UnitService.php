<?php

declare(strict_types=1);

namespace Cosiana\Services;

use Cosiana\Core\Validation\Rules\NumericRule;
use Cosiana\Core\Validation\Rules\RequiredRule;
use Cosiana\Core\Validation\Validator;
use Cosiana\Repositories\RoomTypeRepository;
use Cosiana\Repositories\UnitRepository;

class UnitService
{
    public function __construct(
        private readonly UnitRepository $repository,
        private readonly RoomTypeRepository $roomTypeRepo,
        private readonly AuditLogService $audit
    ) {
    }

    /**
     * Create a new unit.
     *
     * @param array<string, mixed> $data
     * @return int The new unit ID.
     */
    public function create(array $data): int
    {
        $validated = $this->validate($data);

        if (!$this->roomTypeRepo->exists((int) $validated['room_type_id'])) {
            throw new \InvalidArgumentException('The selected room type does not exist.');
        }

        $validated['status'] = 'available';
        $validated['created_at'] = wp_date('Y-m-d H:i:s');

        $id = $this->repository->insert($validated);

        $this->audit->log('created', 'unit', $id, null, $validated);

        return $id;
    }

    /**
     * Update an existing unit.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $before = $this->repository->findOrFail($id);

        $validated = $this->validate($data);

        if (!$this->roomTypeRepo->exists((int) $validated['room_type_id'])) {
            throw new \InvalidArgumentException('The selected room type does not exist.');
        }

        $validated['updated_at'] = wp_date('Y-m-d H:i:s');

        $this->repository->update($id, $validated);

        $this->audit->log('updated', 'unit', $id, $before, $validated);
    }

    /**
     * Delete a unit.
     *
     * // TODO: Add FK check on active contracts before allowing deletion.
     */
    public function delete(int $id): void
    {
        $before = $this->repository->findOrFail($id);

        $this->repository->delete($id);

        $this->audit->log('deleted', 'unit', $id, $before);
    }

    /**
     * Validate unit data.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        $validator = new Validator([
            'code'         => [new RequiredRule()],
            'room_type_id' => [new RequiredRule(), new NumericRule(min: 1)],
        ]);

        return $validator->validate($data);
    }
}
