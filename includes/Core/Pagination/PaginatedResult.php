<?php

declare(strict_types=1);

namespace Cosiana\Core\Pagination;

/**
 * Standardised wrapper for paginated query results.
 *
 * @template T
 */
final class PaginatedResult
{
    /**
     * @param array<T> $items
     */
    public function __construct(
        public readonly array $items,
        public readonly int   $total,
        public readonly int   $page,
        public readonly int   $perPage,
    ) {
    }

    public function totalPages(): int
    {
        return $this->perPage > 0
            ? (int) ceil($this->total / $this->perPage)
            : 0;
    }

    public function hasMorePages(): bool
    {
        return $this->page < $this->totalPages();
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }
}
