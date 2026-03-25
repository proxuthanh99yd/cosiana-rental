<?php

declare(strict_types=1);

namespace Cosiana\Core\Exceptions;

use Throwable;

class DuplicateTransactionException extends BusinessException
{
    public function __construct(
        string $transactionRef,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            sprintf('A transaction with reference "%s" already exists.', $transactionRef),
            'DUPLICATE_TRANSACTION',
            409,
            $previous,
        );
    }
}
