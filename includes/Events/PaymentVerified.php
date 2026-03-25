<?php

declare(strict_types=1);

namespace Cosiana\Events;

class PaymentVerified
{
    public function __construct(
        public readonly int $paymentId,
        public readonly int $invoiceId,
        public readonly int $amount,
        public readonly int $verifiedBy
    ) {
    }
}
