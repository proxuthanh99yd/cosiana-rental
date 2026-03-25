<?php

declare(strict_types=1);

namespace Cosiana\Services;

use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Core\Validation\Rules\NumericRule;
use Cosiana\Core\Validation\Rules\RequiredRule;
use Cosiana\Core\Validation\Validator;
use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\TransferRepository;
use Cosiana\Repositories\UnitRepository;

class TransferService
{
    public function __construct(
        private readonly TransferRepository $repository,
        private readonly ContractRepository $contractRepo,
        private readonly UnitRepository $unitRepo,
        private readonly AvailabilityService $availabilityService,
        private readonly LedgerService $ledgerService,
        private readonly AuditLogService $audit,
    ) {
    }

    /**
     * Create a new unit transfer record and apply all side-effects.
     *
     * @param array<string, mixed> $data
     * @return int The new transfer ID.
     *
     * @throws \Cosiana\Core\Validation\ValidationException  On invalid input.
     * @throws BusinessException                             On business rule violations.
     */
    public function create(array $data): int
    {
        // 1. Validate input fields.
        $validator = new Validator([
            'contract_id'    => [new RequiredRule(), new NumericRule(min: 1)],
            'from_unit_id'   => [new RequiredRule(), new NumericRule(min: 1)],
            'to_unit_id'     => [new RequiredRule(), new NumericRule(min: 1)],
            'price_diff'     => [new RequiredRule(), new NumericRule()],
            'effective_date' => [new RequiredRule()],
        ]);

        $validated = $validator->validate($data);

        $contractId  = (int) $validated['contract_id'];
        $fromUnitId  = (int) $validated['from_unit_id'];
        $toUnitId    = (int) $validated['to_unit_id'];
        $priceDiff   = (int) $validated['price_diff'];
        $effectiveDate = (string) $validated['effective_date'];

        // 2. Validate contract exists and is active.
        $contract = $this->contractRepo->findOrFail($contractId);

        if ($contract['status'] !== 'active') {
            throw new BusinessException(
                'Only active contracts can be transferred.',
                'CONTRACT_NOT_ACTIVE',
            );
        }

        // 3. Validate from_unit matches the contract's current unit.
        if ((int) $contract['unit_id'] !== $fromUnitId) {
            throw new BusinessException(
                'The from-unit does not match the contract\'s current unit.',
                'FROM_UNIT_MISMATCH',
            );
        }

        // 4. Validate to_unit exists.
        $this->unitRepo->findOrFail($toUnitId);

        // 5. Check to_unit has no active contract.
        if ($this->contractRepo->hasActiveContract($toUnitId)) {
            throw new BusinessException(
                'The destination unit already has an active contract.',
                'TO_UNIT_HAS_ACTIVE_CONTRACT',
            );
        }

        // 6. Execute side-effects (transaction managed by UseCase layer).
        // a. Insert the transfer record.
        $insertData = [
            'contract_id'    => $contractId,
            'from_unit_id'   => $fromUnitId,
            'to_unit_id'     => $toUnitId,
            'price_diff'     => $priceDiff,
            'effective_date' => $effectiveDate,
            'created_at'     => wp_date('Y-m-d H:i:s'),
        ];

        $id = $this->repository->insert($insertData);

        // b. Update the contract's unit_id to the new unit.
        $this->contractRepo->update($contractId, [
            'unit_id'    => $toUnitId,
            'updated_at' => wp_date('Y-m-d H:i:s'),
        ]);

        // c. Mark from_unit as available.
        $this->unitRepo->updateStatus($fromUnitId, 'available');

        // d. Mark to_unit as occupied.
        $this->unitRepo->updateStatus($toUnitId, 'occupied');

        // e. Record ledger entry if there is a price difference.
        if ($priceDiff !== 0) {
            $entryType   = $priceDiff > 0 ? 'debit' : 'credit';
            $entryAmount = abs($priceDiff);
            $description = sprintf(
                'Transfer surcharge/discount: contract #%d moved from unit #%d to unit #%d',
                $contractId,
                $fromUnitId,
                $toUnitId,
            );

            $this->ledgerService->appendEntry('contract', $contractId, $entryType, $entryAmount, $description);
        }

        // 7. Audit log.
        $this->audit->log('created', 'transfer', $id, null, $insertData);

        return $id;
    }

    /**
     * Delete is not allowed for transfers (immutable audit records).
     *
     * @throws \LogicException Always.
     */
    public function delete(int $id): void
    {
        throw new \LogicException('Transfers cannot be deleted.');
    }
}
