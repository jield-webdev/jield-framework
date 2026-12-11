<?php

declare(strict_types=1);

namespace Jield\Search\Solr\Expression;

use JetBrains\PhpStorm\Pure;
use Jield\Search\Solr\ExpressionInterface;
use Jield\Search\Solr\Util;
use Stringable;

/**
 * Field query expression
 *
 * Class representing a query limited to specific fields (field:<value>)
 *
 * @deprecated Use \Jield\Search\Solr\QueryBuilder and its typed filters.
 */
class FieldExpression extends Expression implements Stringable
{
    /**
     * Create new field query
     */
    #[Pure]
    public function __construct(
        private readonly ExpressionInterface|string $field,
        ExpressionInterface|string $expr,
    ) {
        parent::__construct(expr: $expr);
    }

    public function __toString(): string
    {
        $field = Util::escape(value: $this->field);
        $expression = Util::sanitize(value: $this->expr);

        if ($this->expr instanceof LocalParamsExpression) {
            return $expression . $field;
        }

        return $field . ':' . $expression;
    }
}
