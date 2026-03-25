<?php

declare(strict_types=1);

namespace Cosiana\Events;

class ContractExpired
{
    public function __construct(
        public readonly int    $contractId,
        public readonly int    $unitId,
        public readonly string $endDate,
    ) {
    }
}
