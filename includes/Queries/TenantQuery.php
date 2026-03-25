<?php

declare(strict_types=1);

namespace Cosiana\Queries;

use Cosiana\Core\Helpers\TenantCrypto;
use Cosiana\Core\Pagination\PaginatedResult;
use Cosiana\Filters\AbstractFilter;
use Cosiana\Repositories\TenantRepository;

class TenantQuery extends AbstractQuery
{
    public function __construct(TenantRepository $repository)
    {
        parent::__construct($repository);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = parent::find($id);

        return $row !== null ? TenantCrypto::decryptRow($row) : null;
    }

    /** @return array<string, mixed> */
    public function findOrFail(int $id): array
    {
        return TenantCrypto::decryptRow(parent::findOrFail($id));
    }

    /** @return PaginatedResult<array<string, mixed>> */
    public function paginate(AbstractFilter $filter, int $page = 1, int $perPage = 20): PaginatedResult
    {
        $result = parent::paginate($filter, $page, $perPage);

        return new PaginatedResult(
            items:   TenantCrypto::decryptRows($result->items),
            total:   $result->total,
            page:    $result->page,
            perPage: $result->perPage,
        );
    }
}
