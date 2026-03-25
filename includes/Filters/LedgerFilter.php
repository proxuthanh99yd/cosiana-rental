<?php

declare(strict_types=1);

namespace Cosiana\Filters;

class LedgerFilter extends AbstractFilter
{
    public function __construct(
        public readonly ?string $entityType = null,
        public readonly ?int    $entityId = null,
        public readonly ?string $entryType = null,
        public readonly ?string $orderby = null,
        public readonly ?string $order = null,
    ) {
    }

    public function toQueryArgs(): array
    {
        $args = $this->buildBaseArgs(
            $this->orderby,
            $this->order,
            null,
        );

        if ($this->entityType !== null && $this->entityType !== '') {
            $args['where']['entity_type'] = $this->entityType;
        }

        if ($this->entityId !== null) {
            $args['where']['entity_id'] = $this->entityId;
        }

        if ($this->entryType !== null && $this->entryType !== '') {
            $args['where']['entry_type'] = $this->entryType;
        }

        return $args;
    }
}
