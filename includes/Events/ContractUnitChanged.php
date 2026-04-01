<?php

declare(strict_types=1);

namespace Cosiana\Events;

class ContractUnitChanged
{
    public function __construct(
        public readonly int $contractId,
        public readonly int $fromUnitId,
        public readonly int $toUnitId,
        public readonly int $priceDiff
    ) {
    }
}
