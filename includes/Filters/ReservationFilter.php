<?php

declare(strict_types=1);

namespace Cosiana\Filters;

class ReservationFilter extends AbstractFilter
{
    public function __construct(
        public readonly ?string $search = null,
        public readonly ?string $status = null,
        public readonly ?int    $unitId = null,
        public readonly ?int    $tenantId = null,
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

        if ($this->unitId !== null) {
            $args['where']['unit_id'] = $this->unitId;
        }

        if ($this->tenantId !== null) {
            $args['where']['tenant_id'] = $this->tenantId;
        }

        return $args;
    }
}
