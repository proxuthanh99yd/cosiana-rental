<?php

declare(strict_types=1);

namespace Cosiana\Events;

class ContractActivated
{
    /**
     * @param int   $contractId
     * @param string $contractNo
     * @param int   $depositAmount      Actual deposit paid (source of truth from invoice)
     * @param int   $depositInvoiceId
     * @param int[] $rentInvoiceIds
     */
    public function __construct(
        public readonly int $contractId,
        public readonly string $contractNo,
        public readonly int $depositAmount,
        public readonly int $depositInvoiceId,
        public readonly array $rentInvoiceIds,
    ) {
    }
}
