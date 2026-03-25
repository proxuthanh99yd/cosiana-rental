<?php

declare(strict_types=1);

namespace Cosiana\Core\Exceptions;

use Throwable;

class InsufficientBalanceException extends BusinessException
{
    public function __construct(
        int $amountRequired,
        int $balance,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            sprintf(
                'Insufficient balance: required %d but only %d is available.',
                $amountRequired,
                $balance,
            ),
            'INSUFFICIENT_BALANCE',
            422,
            $previous,
        );
    }
}
