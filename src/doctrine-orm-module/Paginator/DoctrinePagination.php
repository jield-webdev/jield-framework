<?php

declare(strict_types=1);

namespace DoctrineORMModule\Paginator;

use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use DoctrineORMModule\Paginator\Adapter\OffsetPaginatorAdapter;
use Laminas\Paginator\Paginator;

use function max;

use const PHP_INT_MAX;

final class DoctrinePagination
{
    /**
     * Create a paginator for a numbered page or the 'all' route parameter.
     *
     * @param positive-int $itemsPerPage
     * @param bool $fetchJoinCollection Whether the query fetch-joins a to-many association.
     * @return Paginator<array-key, mixed>
     */
    public static function paginate(
        Query|QueryBuilder $query,
        int|string|null $page = 1,
        int $itemsPerPage = 25,
        bool $fetchJoinCollection = false,
    ): Paginator {
        $paginator = new Paginator(
            adapter: new OffsetPaginatorAdapter($query, $fetchJoinCollection),
            itemCountPerPage: $page === 'all' ? PHP_INT_MAX : $itemsPerPage,
        );

        $pageCount = $paginator->count();
        $paginator->setCurrentPageNumber($pageCount === 0 ? 1 : max(1, (int) $page));

        // Laminas accepts zero here and the list views use it to identify empty results.
        // @mago-expect analysis:possibly-invalid-argument
        $paginator->setPageRange($pageCount);

        return $paginator;
    }
}
