<?php

declare(strict_types=1);

namespace Cosiana\Events;

class ContractTerminated
{
    public function __construct(
        public readonly int $contractId,
        public readonly int $unitId,
    ) {
    }
}
