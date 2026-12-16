<?php

namespace Fixture;

use Doctrine\ORM\Tools\Pagination\Paginator as ORM;
use DoctrineORMModule\Paginator\Adapter\DoctrinePaginator;
use Laminas\Paginator\Paginator;

function customPagination($query, $page, $other)
{
    $items = new Paginator(new DoctrinePaginator(new ORM($query, true)));
    $items->setItemCountPerPage($page === 'all' ? PHP_INT_MAX : 30);
    $items->setCurrentPageNumber($page);
    $items->setPageRange((int) ceil($items->getTotalItemCount() / $items->getItemCountPerPage()));

    $items = new Paginator(new DoctrinePaginator(new ORM($query, false)));
    $items->setItemCountPerPage($page === 'all' ? PHP_INT_MAX : 50);
    $items->setCurrentPageNumber($page);
    $items->setPageRange((int) ceil($items->getTotalItemCount() / $items->getItemCountPerPage()));

    $items = new Paginator(new DoctrinePaginator(new ORM($query, false)));
    $items->setItemCountPerPage($page === 'all' ? PHP_INT_MAX : 30);
    $items->setCurrentPageNumber($page);
    $items->setPageRange((int) ceil($other->getTotalItemCount() / $items->getItemCountPerPage()));
}
