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
        private readonly LedgerService $ledgerService,
        private readonly InvoiceService $invoiceService,
        private readonly AuditLogService $audit,
    ) {
    }

    /**
     * Create a new unit transfer record and apply all side-effects.
     *
     * Flow:
     *  1. Validate input
     *  2. Check contract is active, from_unit matches
     *  3. Check to_unit has no active contract
     *  4. Insert transfer record (with old_rent / new_rent)
     *  5. Update contract unit_id + rent_amount
     *  6. Auto-create adjustment invoice if price differs
     *  7. Record ledger entry
     *  8. Audit log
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
            'new_rent'       => [new RequiredRule(), new NumericRule(min: 1)],
            'effective_date' => [new RequiredRule()],
        ]);

        $validated = $validator->validate($data);

        $contractId    = (int) $validated['contract_id'];
        $fromUnitId    = (int) $validated['from_unit_id'];
        $toUnitId      = (int) $validated['to_unit_id'];
        $newRent       = (int) $validated['new_rent'];
        $effectiveDate = (string) $validated['effective_date'];

        // 2. No back-dating allowed.
        $today = wp_date('Y-m-d');
        if ($effectiveDate < $today) {
            throw new BusinessException(
                'Effective date cannot be in the past.',
                'BACKDATE_NOT_ALLOWED',
            );
        }

        // 3. Validate contract exists and is active.
        $contract = $this->contractRepo->findOrFail($contractId);

        if ($contract['status'] !== 'active') {
            throw new BusinessException(
                'Only active contracts can be transferred.',
                'CONTRACT_NOT_ACTIVE',
            );
        }

        // 4. Validate from_unit matches the contract's current unit.
        $oldRent = (int) $contract['rent_amount'];

        if ((int) $contract['unit_id'] !== $fromUnitId) {
            throw new BusinessException(
                'The from-unit does not match the contract\'s current unit.',
                'FROM_UNIT_MISMATCH',
            );
        }

        // 5. Cannot transfer to the same unit.
        if ($fromUnitId === $toUnitId) {
            throw new BusinessException(
                'The destination unit must be different from the current unit.',
                'SAME_UNIT',
            );
        }

        // 6. Validate to_unit exists.
        $this->unitRepo->findOrFail($toUnitId);

        // 7. Check to_unit has no overlapping contract (active or booking).
        if ($this->contractRepo->hasOverlappingContract($toUnitId, $effectiveDate, (string) $contract['end_date'], $contractId)) {
            throw new BusinessException(
                'The destination unit already has a contract in this period.',
                'TO_UNIT_HAS_OVERLAPPING_CONTRACT',
            );
        }

        // 8. Calculate price difference.
        $priceDiff = $newRent - $oldRent;

        // 9. Insert the transfer record.
        $insertData = [
            'contract_id'    => $contractId,
            'from_unit_id'   => $fromUnitId,
            'to_unit_id'     => $toUnitId,
            'price_diff'     => $priceDiff,
            'old_rent'       => $oldRent,
            'new_rent'       => $newRent,
            'effective_date' => $effectiveDate,
            'created_at'     => wp_date('Y-m-d H:i:s'),
        ];

        $id = $this->repository->insert($insertData);

        // 10. Update the contract: unit_id + rent_amount.
        $this->contractRepo->update($contractId, [
            'unit_id'      => $toUnitId,
            'rent_amount'  => $newRent,
            'updated_at'   => wp_date('Y-m-d H:i:s'),
        ]);

        // 11. Handle price difference.
        //     Upgrade (priceDiff > 0): create adjustment invoice for prorated surcharge.
        //     Downgrade (priceDiff < 0): credit prorated amount to refundable_amount.
        $proratedAmount = 0;
        if ($priceDiff > 0) {
            $proratedAmount = $this->createAdjustmentInvoice(
                $contractId,
                $priceDiff,
                $effectiveDate,
                (string) $contract['end_date'],
            );
        } elseif ($priceDiff < 0) {
            $proratedAmount = $this->calculateProratedAmount(
                abs($priceDiff),
                $effectiveDate,
                (string) $contract['end_date'],
            );
            if ($proratedAmount > 0) {
                $this->contractRepo->atomicIncreaseRefundable($contractId, $proratedAmount);
            }
        }

        // 12. Record ledger entry using the actual prorated amount.
        if ($proratedAmount > 0) {
            $entryType   = $priceDiff > 0 ? 'debit' : 'credit';
            $description = sprintf(
                'Unit change: contract #%d moved from unit #%d to unit #%d (rent %s by %s VND, prorated %s VND)',
                $contractId,
                $fromUnitId,
                $toUnitId,
                $priceDiff > 0 ? 'increased' : 'decreased',
                number_format(abs($priceDiff)),
                number_format($proratedAmount),
            );

            $this->ledgerService->appendEntry('contract', $contractId, $entryType, $proratedAmount, $description);
        }

        // 13. Audit log.
        $this->audit->log('unit_changed', 'transfer', $id, null, $insertData);

        return $id;
    }

    /**
     * Calculate the prorated amount for a price difference.
     *
     * Period: effective_date → min(end_of_current_month, contract end_date).
     * Amount: priceDiff × remaining_days / days_in_month.
     *
     * @return int The prorated amount (always positive), or 0.
     */
    private function calculateProratedAmount(
        int $absPriceDiff,
        string $effectiveDate,
        string $contractEndDate,
    ): int {
        $effective = new \DateTimeImmutable($effectiveDate);
        $endOfMonth = $effective->modify('last day of this month');
        $contractEnd = new \DateTimeImmutable($contractEndDate);

        $periodEnd = $endOfMonth < $contractEnd ? $endOfMonth : $contractEnd;

        $remainingDays = (int) $effective->diff($periodEnd)->days + 1;
        $daysInMonth = (int) $effective->format('t');

        return (int) round($absPriceDiff * $remainingDays / $daysInMonth);
    }

    /**
     * Create a prorated adjustment invoice for a surcharge (upgrade).
     *
     * @return int The prorated amount, or 0 if no invoice was created.
     */
    private function createAdjustmentInvoice(
        int $contractId,
        int $priceDiff,
        string $effectiveDate,
        string $contractEndDate,
    ): int {
        $prorated = $this->calculateProratedAmount(abs($priceDiff), $effectiveDate, $contractEndDate);

        if ($prorated <= 0) {
            return 0;
        }

        $effective = new \DateTimeImmutable($effectiveDate);
        $endOfMonth = $effective->modify('last day of this month');
        $contractEnd = new \DateTimeImmutable($contractEndDate);
        $periodEnd = $endOfMonth < $contractEnd ? $endOfMonth : $contractEnd;

        $this->invoiceService->create([
            'contract_id'  => $contractId,
            'period_start' => $effectiveDate,
            'period_end'   => $periodEnd->format('Y-m-d'),
            'total_amount' => $prorated,
            'due_date'     => $periodEnd->format('Y-m-d'),
        ]);

        return $prorated;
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
