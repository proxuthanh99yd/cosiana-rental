<?php

declare(strict_types=1);

namespace Cosiana\Filters;

class UnitFilter extends AbstractFilter
{
    public function __construct(
        public readonly ?string $search = null,
        public readonly ?string $status = null,
        public readonly ?int    $roomTypeId = null,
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
            ['code'],
        );

        if ($this->status !== null && $this->status !== '') {
            $args['where']['status'] = $this->status;
        }

        if ($this->roomTypeId !== null) {
            $args['where']['room_type_id'] = $this->roomTypeId;
        }

        return $args;
    }
}
