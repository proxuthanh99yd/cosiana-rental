<?php

declare(strict_types=1);

namespace Cosiana\Core\Exceptions;

class EntityNotFoundException extends BusinessException
{
    public function __construct(string $entityType, int|string $identifier)
    {
        parent::__construct(
            sprintf('%s with identifier [%s] not found.', $entityType, (string) $identifier),
            'ENTITY_NOT_FOUND',
            404,
        );
    }
}
