<?php

declare(strict_types=1);

namespace Cosiana\Queries;

use Cosiana\Core\Database\AbstractRepository;
use Cosiana\Core\Exceptions\EntityNotFoundException;
use Cosiana\Core\Pagination\PaginatedResult;
use Cosiana\Filters\AbstractFilter;

abstract class AbstractQuery
{
    public function __construct(
        protected readonly AbstractRepository $repository,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        return $this->repository->find($id);
    }

    /**
     * @return array<string, mixed>
     * @throws EntityNotFoundException
     */
    public function findOrFail(int $id): array
    {
        return $this->repository->findOrFail($id);
    }

    /**
     * @return PaginatedResult<array<string, mixed>>
     */
    public function paginate(AbstractFilter $filter, int $page = 1, int $perPage = 20): PaginatedResult
    {
        $result = $this->repository->paginate($perPage, $page, $filter->toQueryArgs());

        return new PaginatedResult(
            items:   $result['items'],
            total:   $result['total'],
            page:    $page,
            perPage: $perPage,
        );
    }
}
