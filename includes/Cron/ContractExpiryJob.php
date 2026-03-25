<?php

declare(strict_types=1);

namespace Cosiana\Cron;

use Cosiana\Core\Logging\Logger;
use Cosiana\Repositories\ContractRepository;
use Cosiana\UseCases\ContractLifecycleManager;

class ContractExpiryJob
{
    public function __construct(
        private readonly ContractRepository $contractRepo,
        private readonly ContractLifecycleManager $lifecycle,
        private readonly Logger $logger,
    ) {
    }

    /**
     * Expire all active contracts past their end_date.
     */
    public function __invoke(): void
    {
        $contracts = $this->contractRepo->findExpiredContracts();

        foreach ($contracts as $contract) {
            try {
                $this->lifecycle->expire((int) $contract['id']);
            } catch (\Throwable $e) {
                $this->logger->error('cron.contract_expiry_failed', [
                    'contract_id' => $contract['id'],
                    'error'       => $e->getMessage(),
                ]);
            }
        }

        if (count($contracts) > 0) {
            $this->logger->info('cron.contracts_expired', [
                'count' => count($contracts),
            ]);
        }
    }
}
