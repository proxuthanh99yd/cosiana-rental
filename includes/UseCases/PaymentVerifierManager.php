<?php

declare(strict_types=1);

namespace Cosiana\UseCases;

use Cosiana\Core\Events\EventDispatcherInterface;
use Cosiana\Domain\Policies\PaymentPolicy;
use Cosiana\Events\PaymentVerified;
use Cosiana\Services\PaymentService;

class PaymentVerifierManager extends UseCase
{
    public function __construct(
        \Cosiana\Core\Database\TransactionManager $tx,
        \Cosiana\Services\AuditLogService $audit,
        private readonly PaymentService $service,
        private readonly PaymentPolicy $policy,
        private readonly EventDispatcherInterface $events,
    ) {
        parent::__construct($tx, $audit);
    }

    /**
     * Create a new payment record.
     *
     * @param array<string, mixed> $data
     * @return int The new (or existing) payment ID.
     */
    public function create(array $data): int
    {
        return $this->transactional(function () use ($data): int {
            $id = $this->service->create($data);

            $this->auditWrite('created', 'payment', $id, null, $data);

            return $id;
        });
    }

    /**
     * Verify a pending payment.
     */
    public function verify(int $id): void
    {
        $this->transactional(function () use ($id): void {
            $payment = $this->service->findOrFail($id);

            $this->service->verify($id);

            $this->events->dispatchAfterCommit(
                new PaymentVerified(
                    $id,
                    (int) $payment['invoice_id'],
                    (int) $payment['amount'],
                    get_current_user_id() ?: 0,
                ),
            );
        });
    }

    /**
     * Reject a pending payment.
     */
    public function reject(int $id): void
    {
        $payment = $this->service->findOrFail($id);

        $this->policy->assertCanReject($payment);

        $this->service->reject($id);
    }

    /**
     * Update editable fields on a pending payment.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $payment = $this->service->findOrFail($id);

        $this->policy->assertCanEdit($payment);

        $this->service->update($id, $data);
    }

    /**
     * Delete a pending payment.
     */
    public function delete(int $id): void
    {
        $payment = $this->service->findOrFail($id);

        $this->policy->assertCanDelete($payment);

        $this->service->delete($id);
    }
}
