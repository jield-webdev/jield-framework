<?php

declare(strict_types=1);

namespace DoctrineORMModule\Paginator\Adapter;

use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\OffsetPaginator;
use Doctrine\ORM\Tools\Pagination\Window;
use Laminas\Paginator\Adapter\AdapterInterface;
use Override;

/** @implements AdapterInterface<array-key, mixed> */
final class OffsetPaginatorAdapter implements AdapterInterface
{
    private readonly Query $query;

    /** @var OffsetPaginator<mixed> */
    private readonly OffsetPaginator $paginator;

    private ?int $totalCount = null;

    public function __construct(Query|QueryBuilder $query, bool $fetchJoinCollection)
    {
        $this->query = $query instanceof QueryBuilder ? $query->getQuery() : $query;
        $this->paginator = new OffsetPaginator(fetchJoinCollection: $fetchJoinCollection);
    }

    /** @return array<array-key, mixed> */
    #[Override]
    public function getItems(int $offset, int $itemCountPerPage): array
    {
        return $this->paginator->paginate($this->query, new Window($offset, $itemCountPerPage))->getItems();
    }

    #[Override]
    public function count(): int
    {
        return $this->totalCount ??= $this->paginator->getTotalCount($this->query);
    }
}
