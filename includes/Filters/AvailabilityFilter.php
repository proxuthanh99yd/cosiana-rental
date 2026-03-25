<?php

declare(strict_types=1);

namespace Cosiana\Filters;

class AvailabilityFilter extends AbstractFilter
{
    public function __construct(
        public readonly ?int    $unitId = null,
        public readonly ?string $status = null,
        public readonly ?int    $month = null,
        public readonly ?int    $year = null,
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

        if ($this->unitId !== null) {
            $args['where']['unit_id'] = $this->unitId;
        }

        if ($this->status !== null && $this->status !== '') {
            $args['where']['status'] = $this->status;
        }

        if ($this->month !== null) {
            $args['where']['avail_month'] = $this->month;
        }

        if ($this->year !== null) {
            $args['where']['avail_year'] = $this->year;
        }

        return $args;
    }
}
