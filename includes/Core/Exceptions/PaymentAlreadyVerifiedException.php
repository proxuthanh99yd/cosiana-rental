<?php

declare(strict_types=1);

namespace Cosiana\Core\Exceptions;

use Throwable;

class PaymentAlreadyVerifiedException extends BusinessException
{
    public function __construct(
        int $paymentId,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            sprintf('Payment #%d has already been verified.', $paymentId),
            'PAYMENT_ALREADY_VERIFIED',
            409,
            $previous,
        );
    }
}
