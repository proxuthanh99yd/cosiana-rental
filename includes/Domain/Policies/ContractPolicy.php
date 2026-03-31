<?php

declare(strict_types=1);

namespace Cosiana\Domain\Policies;

use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Core\Exceptions\InvalidStateTransitionException;

class ContractPolicy
{
    /**
     * Assert that a contract can be activated (booking → active).
     *
     * @param array<string, mixed> $contract
     * @throws InvalidStateTransitionException
     */
    public function assertCanActivate(array $contract): void
    {
        if ($contract['status'] !== 'booking') {
            throw new InvalidStateTransitionException('contract', $contract['status'], 'activate');
        }
    }

    /**
     * Assert that a contract can be terminated.
     *
     * @param array<string, mixed> $contract
     * @throws InvalidStateTransitionException
     */
    public function assertCanTerminate(array $contract): void
    {
        if (!in_array($contract['status'], ['booking', 'active'], true)) {
            throw new InvalidStateTransitionException('contract', $contract['status'], 'terminate');
        }
    }

    /**
     * Assert that a contract can be expired (cron-driven).
     *
     * Only active contracts can expire.
     *
     * @param array<string, mixed> $contract
     * @throws InvalidStateTransitionException
     */
    public function assertCanExpire(array $contract): void
    {
        if ($contract['status'] !== 'active') {
            throw new InvalidStateTransitionException('contract', $contract['status'], 'expire');
        }
    }

    /**
     * Assert that a contract can change unit (only active contracts).
     *
     * @param array<string, mixed> $contract
     * @throws InvalidStateTransitionException
     */
    public function assertCanChangeUnit(array $contract): void
    {
        if ($contract['status'] !== 'active') {
            throw new InvalidStateTransitionException('contract', $contract['status'], 'change_unit');
        }
    }

    /**
     * Assert that a contract can be deleted.
     *
     * @param array<string, mixed> $contract
     * @throws BusinessException
     */
    public function assertCanDelete(array $contract): void
    {
        if ($contract['status'] === 'active') {
            throw new BusinessException(
                'Active contracts cannot be deleted. Terminate the contract first.',
                'CANNOT_DELETE_ACTIVE_CONTRACT',
            );
        }
    }
}
