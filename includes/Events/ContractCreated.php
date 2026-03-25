<?php

declare(strict_types=1);

namespace Cosiana\Events;

class ContractCreated
{
    public function __construct(
        public readonly int $contractId,
        public readonly string $contractNo,
        public readonly int $tenantId,
        public readonly int $unitId
    ) {
    }
}
