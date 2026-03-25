<?php

declare(strict_types=1);

namespace Cosiana\Filters;

abstract class AbstractFilter
{
    /**
     * Convert this filter into the args array expected by AbstractRepository::all() / paginate().
     *
     * @return array<string, mixed>
     */
    abstract public function toQueryArgs(): array;

    /**
     * Build common args shared by all filters: orderby, order, search, search_columns.
     *
     * @param string[] $searchColumns
     * @return array<string, mixed>
     */
    protected function buildBaseArgs(
        ?string $orderby,
        ?string $order,
        ?string $search,
        array   $searchColumns = [],
    ): array {
        $args = [];

        if ($orderby !== null && $orderby !== '') {
            $args['orderby'] = $orderby;
            $args['order']   = ($order !== null && strtoupper($order) === 'ASC') ? 'ASC' : 'DESC';
        }

        if ($search !== null && $search !== '') {
            $args['search']         = $search;
            $args['search_columns'] = $searchColumns;
        }

        return $args;
    }
}
