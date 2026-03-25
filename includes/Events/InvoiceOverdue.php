<?php

declare(strict_types=1);

namespace Cosiana\Events;

class InvoiceOverdue
{
    public function __construct(
        public readonly int $invoiceId,
        public readonly int $contractId,
    ) {
    }
}
