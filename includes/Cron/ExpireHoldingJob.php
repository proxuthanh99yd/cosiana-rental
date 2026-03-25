<?php

declare(strict_types=1);

namespace Cosiana\Cron;

use Cosiana\Core\Logging\Logger;
use Cosiana\Repositories\ReservationRepository;
use Cosiana\Repositories\UnitRepository;

class ExpireHoldingJob
{
    public function __construct(
        private readonly ReservationRepository $reservationRepo,
        private readonly UnitRepository $unitRepo,
        private readonly Logger $logger,
    ) {
    }

    /**
     * Expire pending reservations whose holding period has passed.
     */
    public function __invoke(): void
    {
        $expired = $this->reservationRepo->findExpiredHoldings();

        foreach ($expired as $reservation) {
            try {
                $reservationId = (int) $reservation['id'];

                $this->reservationRepo->update($reservationId, [
                    'status'     => 'expired',
                    'updated_at' => wp_date('Y-m-d H:i:s'),
                ]);

                $this->unitRepo->updateStatus(
                    (int) $reservation['unit_id'],
                    'available',
                );
            } catch (\Throwable $e) {
                $this->logger->error('cron.expire_holding_failed', [
                    'reservation_id' => $reservation['id'],
                    'error'          => $e->getMessage(),
                ]);
            }
        }

        if (count($expired) > 0) {
            $this->logger->info('cron.holdings_expired', [
                'count' => count($expired),
            ]);
        }
    }
}
