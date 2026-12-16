<?php

namespace Fixture;

use Laminas\Paginator\Paginator;

function configure(Paginator $paginator, int $total)
{
    $paginator::setDefaultItemCountPerPage(count: 25);
    $paginator->setPageRange(pageRange: ceil($total / $paginator::getDefaultItemCountPerPage()));
}
-----
<?php

namespace Fixture;

use Laminas\Paginator\Paginator;

function configure(Paginator $paginator, int $total)
{
    $paginator->setItemCountPerPage(itemCountPerPage: 25);
    $paginator->setPageRange(pageRange: (int) ceil($total / $paginator->getItemCountPerPage()));
}
