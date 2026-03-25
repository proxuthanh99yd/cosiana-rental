<?php

declare(strict_types=1);

namespace Cosiana\Core\Exceptions;

class InvalidStateTransitionException extends BusinessException
{
    public function __construct(
        string $entity,
        string $currentState,
        string $attemptedAction,
    ) {
        parent::__construct(
            sprintf(
                'Cannot %s %s in "%s" state.',
                $attemptedAction,
                $entity,
                $currentState,
            ),
            'INVALID_STATE_TRANSITION',
        );
    }
}
