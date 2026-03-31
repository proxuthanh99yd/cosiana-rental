<?php

declare(strict_types=1);

namespace Cosiana\Services;

use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Core\Validation\Rules\DateRangeRule;
use Cosiana\Core\Validation\Rules\NotInPastRule;
use Cosiana\Core\Validation\Rules\NumericRule;
use Cosiana\Core\Validation\Rules\RequiredRule;
use Cosiana\Core\Validation\Validator;
use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\TenantRepository;
use Cosiana\Repositories\UnitRepository;

class ContractService
{
    public function __construct(
        private readonly ContractRepository $repository,
        private readonly UnitRepository $unitRepo,
        private readonly TenantRepository $tenantRepo,
        private readonly AuditLogService $audit,
    ) {
    }

    /**
     * Find a contract by ID or throw EntityNotFoundException.
     *
     * @return array<string, mixed>
     */
    public function findOrFail(int $id): array
    {
        return $this->repository->findOrFail($id);
    }

    /**
     * Create a new contract.
     *
     * @param array<string, mixed> $data
     * @return int The new contract ID.
     */
    public function create(array $data): int
    {
        $validated = $this->validateCreate($data);

        if (!$this->unitRepo->exists((int) $validated['unit_id'])) {
            throw new \InvalidArgumentException('The selected unit does not exist.');
        }

        if (!$this->tenantRepo->exists((int) $validated['tenant_id'])) {
            throw new \InvalidArgumentException('The selected tenant does not exist.');
        }

        if ($this->repository->hasOverlappingContract(
            (int) $validated['unit_id'],
            $validated['start_date'],
            $validated['end_date'],
        )) {
            throw new BusinessException(
                __('This unit already has an active or booking contract in the selected date range.', 'cosiana-rental'),
                'OVERLAPPING_CONTRACT',
            );
        }

        $year = (int) date('Y');

        // Retry loop to handle concurrent sequence number collisions.
        $maxRetries = 3;
        $lastError = null;
        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            $seq = $this->repository->getNextSequence($year);
            $contractNo = sprintf('CSN-%04d-%04d', $year, $seq);

            // Check if this contract_no already exists (race condition guard).
            if ($this->repository->findByContractNo($contractNo) === null) {
                break; // Unique number found.
            }

            if ($attempt === $maxRetries) {
                throw new BusinessException(
                    'Unable to generate a unique contract number. Please try again.',
                    'SEQUENCE_COLLISION',
                );
            }
        }

        $insertData = [
            'contract_no'    => $contractNo,
            'unit_id'        => (int) $validated['unit_id'],
            'tenant_id'      => (int) $validated['tenant_id'],
            'start_date'     => $validated['start_date'],
            'end_date'       => $validated['end_date'],
            'rent_amount'    => (int) $validated['rent_amount'],
            'deposit_amount' => (int) $validated['deposit_amount'],
            'notes'          => isset($data['notes']) && $data['notes'] !== '' ? (string) $data['notes'] : null,
            'status'         => 'booking',
            'created_by'     => get_current_user_id() ?: null,
            'created_at'     => wp_date('Y-m-d H:i:s'),
        ];

        $id = $this->repository->insert($insertData);

        return $id;
    }

    /**
     * Activate a booking contract (booking → active).
     *
     * @throws BusinessException If the contract is not in booking status.
     */
    public function activate(int $id): void
    {
        $contract = $this->repository->findOrFail($id);

        if ($contract['status'] !== 'booking') {
            throw new BusinessException(
                'Only booking contracts can be activated.',
                'CONTRACT_NOT_BOOKING',
            );
        }

        $this->repository->update($id, [
            'status'     => 'active',
            'updated_at' => wp_date('Y-m-d H:i:s'),
        ]);

        $this->audit->log('activated', 'contract', $id, $contract);
    }

    /**
     * Increase the refundable amount on a contract.
     */
    public function increaseRefundable(int $id, int $amount): void
    {
        $this->repository->findOrFail($id);
        $this->repository->atomicIncreaseRefundable($id, $amount);
    }

    /**
     * Decrease the refundable amount on a contract.
     *
     * @throws BusinessException If insufficient refundable balance (race condition guard).
     */
    public function decreaseRefundable(int $id, int $amount): void
    {
        $this->repository->findOrFail($id);
        $success = $this->repository->atomicDecreaseRefundable($id, $amount);

        if (!$success) {
            throw new BusinessException(
                'Insufficient refundable balance. The amount may have changed concurrently.',
                'INSUFFICIENT_CREDIT',
            );
        }
    }

    /**
     * Update editable fields on an existing contract.
     *
     * Only rent_amount, deposit_amount, and end_date may be changed.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $before = $this->repository->findOrFail($id);

        // Guard: terminated/expired contracts cannot be edited.
        if (in_array($before['status'], ['terminated', 'expired'], true)) {
            throw new BusinessException(
                __('Terminated or expired contracts cannot be edited.', 'cosiana-rental'),
                'CONTRACT_NOT_EDITABLE',
            );
        }

        // Merge start_date from existing contract for DateRangeRule validation.
        $data['start_date'] = $before['start_date'];

        $validated = $this->validateUpdate($data);

        // Check for overlapping contracts when end_date changes.
        $newEndDate = $validated['end_date'];
        if ($newEndDate !== $before['end_date']) {
            $unitId = (int) $before['unit_id'];
            if ($this->repository->hasOverlappingContract($unitId, $before['start_date'], $newEndDate, $id)) {
                throw new BusinessException(
                    __('Extending this contract would overlap with another contract on the same unit.', 'cosiana-rental'),
                    'OVERLAPPING_CONTRACT',
                );
            }
        }

        $updateData = [
            'rent_amount'    => (int) $validated['rent_amount'],
            'deposit_amount' => (int) $validated['deposit_amount'],
            'end_date'       => $validated['end_date'],
            'notes'          => isset($data['notes']) ? (string) $data['notes'] : null,
            'updated_at'     => wp_date('Y-m-d H:i:s'),
        ];

        $this->repository->update($id, $updateData);
    }

    /**
     * Terminate an active contract and release the unit.
     */
    public function terminate(int $id): void
    {
        $contract = $this->repository->findOrFail($id);

        if (!in_array($contract['status'], ['booking', 'active'], true)) {
            throw new BusinessException(
                'Only booking or active contracts can be terminated.',
                'CONTRACT_NOT_TERMINABLE',
            );
        }

        $this->repository->update($id, [
            'status'     => 'terminated',
            'updated_at' => wp_date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Expire an active contract whose end_date has passed (cron-driven).
     */
    public function expire(int $id): void
    {
        $contract = $this->repository->findOrFail($id);

        if ($contract['status'] !== 'active') {
            throw new BusinessException(
                'Only active contracts can be expired.',
                'CONTRACT_NOT_EXPIRABLE',
            );
        }

        $this->repository->update($id, [
            'status'     => 'expired',
            'updated_at' => wp_date('Y-m-d H:i:s'),
        ]);

        $this->audit->log('expired', 'contract', $id, $contract);
    }

    /**
     * Delete a contract.
     *
     * Only non-active contracts may be deleted.
     */
    public function delete(int $id): void
    {
        $contract = $this->repository->findOrFail($id);

        if ($contract['status'] === 'active') {
            throw new BusinessException(
                'Active contracts cannot be deleted. Terminate the contract first.',
                'CANNOT_DELETE_ACTIVE_CONTRACT',
            );
        }

        $this->repository->delete($id);

        $this->audit->log('deleted', 'contract', $id, $contract);
    }

    /**
     * Validate data for contract creation.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validateCreate(array $data): array
    {
        $validator = new Validator([
            'unit_id'        => [new RequiredRule(), new NumericRule(min: 1)],
            'tenant_id'      => [new RequiredRule(), new NumericRule(min: 1)],
            'start_date'     => [new RequiredRule(), new NotInPastRule()],
            'end_date'       => [new RequiredRule(), new DateRangeRule()],
            'rent_amount'    => [new RequiredRule(), new NumericRule(min: 1)],
            'deposit_amount' => [new RequiredRule(), new NumericRule(min: 0)],
        ]);

        return $validator->validate($data);
    }

    /**
     * Validate data for contract update.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validateUpdate(array $data): array
    {
        $validator = new Validator([
            'rent_amount'    => [new RequiredRule(), new NumericRule(min: 1)],
            'deposit_amount' => [new RequiredRule(), new NumericRule(min: 0)],
            'end_date'       => [new RequiredRule(), new DateRangeRule()],
        ]);

        return $validator->validate($data);
    }
}
