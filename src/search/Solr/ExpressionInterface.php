<?php

declare(strict_types=1);

namespace Jield\Search\Solr;

/** @deprecated Use \Jield\Search\Solr\QueryBuilder and its typed filters. */
interface ExpressionInterface
{
    public function isEqual(string $expr): bool;

    public function __toString(): string;
}
