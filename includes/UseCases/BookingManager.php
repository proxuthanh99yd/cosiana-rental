<?php

declare(strict_types=1);

namespace Cosiana\UseCases;

use Cosiana\Core\Database\TransactionManager;
use Cosiana\Core\Events\EventDispatcherInterface;
use Cosiana\Events\ContractCreated;
use Cosiana\Repositories\ContractRepository;
use Cosiana\Services\AuditLogService;
use Cosiana\Services\BookingService;

class BookingManager extends UseCase
{
    public function __construct(
        TransactionManager $tx,
        AuditLogService $audit,
        private readonly BookingService $bookingService,
        private readonly ContractRepository $contractRepo,
        private readonly EventDispatcherInterface $events,
    ) {
        parent::__construct($tx, $audit);
    }

    /**
     * Create a booking: contract (status=booking) + deposit invoice.
     *
     * Rent invoices are NOT generated here — they are created automatically
     * when the deposit is fully paid (via PaymentVerifierManager::verify).
     *
     * @param array<string, mixed> $data
     * @return array{contract_id: int, deposit_invoice_id: int}
     */
    public function create(array $data): array
    {
        return $this->transactional(function () use ($data): array {
            $result = $this->bookingService->createBooking($data);

            $contract = $this->contractRepo->findOrFail($result['contract_id']);

            // Save optional notes on the contract
            $updateData = [];
            if (isset($data['notes']) && $data['notes'] !== '') {
                $updateData['notes'] = (string) $data['notes'];
            }
            if (!empty($updateData)) {
                $this->contractRepo->update($result['contract_id'], $updateData);
            }

            $this->events->dispatchAfterCommit(
                new ContractCreated(
                    $result['contract_id'],
                    (string) $contract['contract_no'],
                    (int) $contract['tenant_id'],
                    (int) $contract['unit_id'],
                ),
            );

            return $result;
        });
    }
}
