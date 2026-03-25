<?php

declare(strict_types=1);

namespace Cosiana\Filters;

class TransferFilter extends AbstractFilter
{
    public function __construct(
        public readonly ?string $search = null,
        public readonly ?int    $contractId = null,
        public readonly ?string $orderby = null,
        public readonly ?string $order = null,
    ) {
    }

    public function toQueryArgs(): array
    {
        $args = $this->buildBaseArgs(
            $this->orderby,
            $this->order,
            $this->search,
        );

        if ($this->contractId !== null) {
            $args['where']['contract_id'] = $this->contractId;
        }

        return $args;
    }
}
