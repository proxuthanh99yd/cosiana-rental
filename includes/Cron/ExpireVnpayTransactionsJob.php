<?php

declare(strict_types=1);

namespace Cosiana\Cron;

use Cosiana\Core\Logging\Logger;
use Cosiana\Repositories\VnpayTransactionRepository;

/**
 * Cron job: Expire pending VNPay transactions past their expiry time.
 *
 * Runs hourly. Marks all pending transactions with expired_at < NOW() as "expired".
 */
class ExpireVnpayTransactionsJob
{
    public function __construct(
        private readonly VnpayTransactionRepository $txnRepo,
        private readonly Logger $logger,
    ) {
    }

    public function __invoke(): void
    {
        $count = $this->txnRepo->expirePending();

        if ($count > 0) {
            $this->logger->info('VNPay: expired pending transactions', ['count' => $count]);
        }
    }
}
