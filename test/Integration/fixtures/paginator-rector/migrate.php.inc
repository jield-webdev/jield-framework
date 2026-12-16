<?php

namespace Fixture;

use Doctrine\ORM\Tools\Pagination\Paginator as ORMPaginator;
use DoctrineORMModule\Paginator\Adapter\DoctrinePaginator as PaginatorAdapter;
use Laminas\Paginator\Paginator;

class RiskyTaskController
{
    public function listAction($filterPlugin)
    {
        $riskyTaskQuery = $this->riskyTaskService->findFiltered(entity: RiskyTask::class, searchFormResult: $filterPlugin->getFilter());

        $paginator = new Paginator(adapter: new PaginatorAdapter(paginator: new ORMPaginator(query: $riskyTaskQuery, fetchJoinCollection: false)));
        $paginator->setItemCountPerPage(itemCountPerPage: $page === 'all' ? PHP_INT_MAX : 30);
        $paginator->setCurrentPageNumber(pageNumber: $page);
        $paginator->setPageRange(pageRange: (int) ceil(num: $paginator->getTotalItemCount() / $paginator->getItemCountPerPage()));

        return $paginator;
    }
}
-----
<?php

namespace Fixture;

use DoctrineORMModule\Paginator\DoctrinePagination;
use Doctrine\ORM\Tools\Pagination\Paginator as ORMPaginator;
use DoctrineORMModule\Paginator\Adapter\DoctrinePaginator as PaginatorAdapter;
use Laminas\Paginator\Paginator;

class RiskyTaskController
{
    public function listAction($filterPlugin)
    {
        $page = $this->params('page');
        $riskyTaskQuery = $this->riskyTaskService->findFiltered(entity: RiskyTask::class, searchFormResult: $filterPlugin->getFilter());

        $paginator = DoctrinePagination::paginate(query: $riskyTaskQuery, page: $page);

        return $paginator;
    }
}
