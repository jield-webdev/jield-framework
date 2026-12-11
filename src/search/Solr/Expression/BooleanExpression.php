<?php

declare(strict_types=1);

namespace Jield\Search\Solr\Expression;

use JetBrains\PhpStorm\Pure;
use Jield\Search\Solr\ExpressionInterface;
use Jield\Search\Solr\Util;
use Stringable;

/**
 * Boolean expression class
 *
 * Class to construct bool queries (+<term> or -<term>)
 *
 * @deprecated Use \Jield\Search\Solr\QueryBuilder and its typed filters.
 */
class BooleanExpression extends Expression implements Stringable
{
    final public const string OPERATOR_REQUIRED = '+';
    final public const string OPERATOR_PROHIBITED = '-';

    /**
     * Create new expression object
     *
     * @param bool $useNotNotation use the NOT notation: (*:* NOT <expr>), e.g. (*:* NOT fieldName:*)
     */
    #[Pure]
    public function __construct(
        private readonly string $operator,
        ExpressionInterface|string $expr,
        private readonly bool $useNotNotation = false,
    ) {
        parent::__construct(expr: $expr);
    }

    public function __toString(): string
    {
        return $this->useNotNotation
            ? '(*:* NOT ' . Util::escape(value: $this->expr) . ')'
            : $this->operator . Util::escape(value: $this->expr);
    }
}
