<?php

declare(strict_types=1);

namespace Cosiana\Domain\Policies;

use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Core\Exceptions\InvalidStateTransitionException;

class ContractPolicy
{
    /**
     * Assert that a contract can be terminated.
     *
     * @param array<string, mixed> $contract
     * @throws InvalidStateTransitionException
     */
    public function assertCanTerminate(array $contract): void
    {
        if ($contract['status'] !== 'active') {
            throw new InvalidStateTransitionException('contract', $contract['status'], 'terminate');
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
