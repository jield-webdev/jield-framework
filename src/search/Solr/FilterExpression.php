<?php

declare(strict_types=1);

namespace Jield\Search\Solr;

use Stringable;

final readonly class FilterExpression implements Stringable
{
    /** @internal Use FilterExpressionBuilder to create expressions. */
    public function __construct(
        private string $expression,
    ) {
    }

    public function __toString(): string
    {
        return $this->expression;
    }
}
