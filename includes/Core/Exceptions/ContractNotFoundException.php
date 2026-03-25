<?php

declare(strict_types=1);

namespace Cosiana\Core\Exceptions;

use Throwable;

class ContractNotFoundException extends BusinessException
{
    public function __construct(
        int|string $identifier,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            sprintf('Contract "%s" was not found.', (string) $identifier),
            'CONTRACT_NOT_FOUND',
            404,
            $previous,
        );
    }
}
