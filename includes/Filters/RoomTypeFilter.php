<?php

declare(strict_types=1);

namespace Cosiana\Filters;

class RoomTypeFilter extends AbstractFilter
{
    public function __construct(
        public readonly ?string $search = null,
        public readonly ?int    $propertyId = null,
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
            ['name'],
        );

        if ($this->propertyId !== null) {
            $args['where']['property_id'] = $this->propertyId;
        }

        return $args;
    }
}
