<?php

declare(strict_types=1);

namespace Cosiana\Domain\Policies;

use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Core\Exceptions\UnitNotAvailableException;
use Cosiana\Repositories\ContractRepository;

class UnitAvailabilityPolicy
{
    public function __construct(
        private readonly ContractRepository $contractRepo,
    ) {
    }

    /**
     * Assert that a unit has no active contract and is available.
     *
     * @throws UnitNotAvailableException
     */
    public function assertAvailable(int $unitId): void
    {
        if ($this->contractRepo->hasActiveContract($unitId)) {
            throw new UnitNotAvailableException($unitId);
        }
    }

    /**
     * Assert that the destination unit is available for a transfer.
     *
     * @throws BusinessException
     */
    public function assertAvailableForTransfer(int $toUnitId): void
    {
        if ($this->contractRepo->hasActiveContract($toUnitId)) {
            throw new BusinessException(
                'The destination unit already has an active contract.',
                'TO_UNIT_HAS_ACTIVE_CONTRACT',
            );
        }
    }
}
