<?php

declare(strict_types=1);

namespace Cosiana\Filters;

class InvoiceFilter extends AbstractFilter
{
    public function __construct(
        public readonly ?string $search = null,
        public readonly ?string $status = null,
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

        if ($this->status !== null && $this->status !== '') {
            $args['where']['status'] = $this->status;
        }

        if ($this->contractId !== null) {
            $args['where']['contract_id'] = $this->contractId;
        }

        return $args;
    }
}
