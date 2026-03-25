<?php

declare(strict_types=1);

namespace Cosiana\Filters;

class TenantFilter extends AbstractFilter
{
    public function __construct(
        public readonly ?string $search = null,
        public readonly ?string $orderby = null,
        public readonly ?string $order = null,
    ) {
    }

    public function toQueryArgs(): array
    {
        return $this->buildBaseArgs(
            $this->orderby,
            $this->order,
            $this->search,
            ['name', 'phone', 'email'],
        );
    }
}
