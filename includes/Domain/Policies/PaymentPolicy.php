<?php

declare(strict_types=1);

namespace Cosiana\Domain\Policies;

use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Core\Exceptions\PaymentAlreadyVerifiedException;

class PaymentPolicy
{
    /**
     * Assert that a payment can be verified.
     *
     * @param array<string, mixed> $payment
     * @throws PaymentAlreadyVerifiedException|BusinessException
     */
    public function assertCanVerify(array $payment): void
    {
        $this->assertPendingStatus($payment, 'verified');
    }

    /**
     * Assert that a payment can be rejected.
     *
     * @param array<string, mixed> $payment
     * @throws BusinessException
     */
    public function assertCanReject(array $payment): void
    {
        $this->assertPendingStatus($payment, 'rejected');
    }

    /**
     * Assert that a payment can be edited.
     *
     * @param array<string, mixed> $payment
     * @throws \LogicException
     */
    public function assertCanEdit(array $payment): void
    {
        if ((string) $payment['status'] !== 'pending') {
            throw new \LogicException(
                sprintf('Payment #%d cannot be edited: only pending payments may be updated.', (int) $payment['id']),
            );
        }
    }

    /**
     * Assert that a payment can be deleted.
     *
     * @param array<string, mixed> $payment
     * @throws \LogicException
     */
    public function assertCanDelete(array $payment): void
    {
        if ((string) $payment['status'] !== 'pending') {
            throw new \LogicException(
                sprintf('Payment #%d cannot be deleted: only pending payments may be deleted.', (int) $payment['id']),
            );
        }
    }

    /**
     * @param array<string, mixed> $payment
     * @throws BusinessException
     */
    private function assertPendingStatus(array $payment, string $targetAction): void
    {
        $status = (string) $payment['status'];

        if ($status === 'verified') {
            throw new PaymentAlreadyVerifiedException((int) $payment['id']);
        }

        if ($status !== 'pending') {
            throw new BusinessException(
                sprintf('Payment #%d cannot be %s: current status is "%s".', (int) $payment['id'], $targetAction, $status),
                'PAYMENT_NOT_PENDING',
            );
        }
    }
}
