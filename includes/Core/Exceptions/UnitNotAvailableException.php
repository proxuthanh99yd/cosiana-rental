<?php

declare(strict_types=1);

namespace Cosiana\Core\Exceptions;

use Throwable;

class UnitNotAvailableException extends BusinessException
{
    public function __construct(
        int $unitId,
        string $dateRange = '',
        ?Throwable $previous = null,
    ) {
        $message = $dateRange !== ''
            ? sprintf('Unit #%d is not available for the requested date range: %s.', $unitId, $dateRange)
            : sprintf('Unit #%d is not available.', $unitId);

        parent::__construct(
            $message,
            'UNIT_NOT_AVAILABLE',
            409,
            $previous,
        );
    }
}
