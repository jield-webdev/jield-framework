<?php

namespace Fixture;

use Doctrine\ORM\Tools\Pagination\Paginator as ORM;
use DoctrineORMModule\Paginator\Adapter\DoctrinePaginator;
use DoctrineORMModule\Paginator\DoctrinePagination;
use Laminas\Paginator\Paginator;

class ListController
{
    public function listAction($query)
    {
        $page = $this->params()->fromRoute('page', 1);
        $items = new Paginator(new DoctrinePaginator(new ORM($query, false)));
        $items->setItemCountPerPage($page === 'all' ? PHP_INT_MAX : 30);
        $items->setCurrentPageNumber((int) $page);
        $items->setPageRange((int) ceil($items->getTotalItemCount() / $items->getItemCountPerPage()));

        $items = DoctrinePagination::paginate(query: $query, page: $page, itemsPerPage: 25);

        return $items;
    }
}
-----
<?php

namespace Fixture;

use Doctrine\ORM\Tools\Pagination\Paginator as ORM;
use DoctrineORMModule\Paginator\Adapter\DoctrinePaginator;
use DoctrineORMModule\Paginator\DoctrinePagination;
use Laminas\Paginator\Paginator;

class ListController
{
    public function listAction($query)
    {
        $page = $this->params()->fromRoute('page', 1);
        $items = DoctrinePagination::paginate(query: $query, page: $page);

        return $items;
    }
}
