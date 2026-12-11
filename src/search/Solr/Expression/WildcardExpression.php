<?php

declare(strict_types=1);

namespace Jield\Search\Solr\Expression;

use Jield\Search\Solr\ExpressionInterface;
use Stringable;

use function substr;

/**
 * Wildcard expression class
 *
 * Wildcard expression class is used to generate queries with wildcard expressions in the like of <prefix>*,
 * <prefix>*<suffix>, <prefix>? or <prefix>?<suffix>.
 *
 * @deprecated Use \Jield\Search\Solr\QueryBuilder and its typed filters.
 */
class WildcardExpression extends Expression implements Stringable
{
    /**
     * Create new wildcard query object
     */
    public function __construct(
        private readonly string $wildcard,
        private readonly ExpressionInterface|string $prefix = '*',
        private readonly ExpressionInterface|string $suffix = '*',
    ) {
    }

    public function __toString(): string
    {
        if ($this->wildcard === '*') {
            return '*';
        }

        // These alternatives are mutually exclusive; the following code consumes the selected state.
        // @mago-expect lint:no-else-clause(1)
        if ($this->prefix instanceof PhraseExpression) {
            $prefix = substr(string: (string) $this->prefix, offset: 0, length: -1);
            $phrasePrefix = true;
        } else {
            $prefix = (string) $this->prefix; // Util::escape(value: $this->prefix);
            $phrasePrefix = false;
        }

        // These alternatives are mutually exclusive; the following code consumes the selected state.
        // @mago-expect lint:no-else-clause(1)
        if ($this->suffix instanceof PhraseExpression) {
            $suffix = substr(string: (string) $this->suffix, offset: 1);
            $phraseSuffix = true;
        } else {
            $suffix = (string) $this->suffix; //Util::escape(value: $this->suffix);
            $phraseSuffix = false;
        }

        $expr = !$phrasePrefix && $phraseSuffix ? '"' : '';
        $expr .= $prefix;
        $expr .= $this->wildcard;
        $expr .= $phrasePrefix && !$phraseSuffix && !$suffix ? '"' : '';
        $expr .= $suffix;
        $expr .= $phrasePrefix && !$phraseSuffix && $suffix ? '"' : '';

        return $expr;
    }
}
