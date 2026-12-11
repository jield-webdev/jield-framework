<?php

declare(strict_types=1);

namespace Jield\Search\Solr;

use InvalidArgumentException;
use Solarium\QueryType\Select\Query\Query;

final class QueryBuilder
{
    public function __construct(
        private readonly Query $query,
    ) {
    }

    /**
     * Search indexed text using eDisMax. An empty field list uses the configured qf or df.
     *
     * @param array<int|string, string|int|float> $fields Field names or field => boost pairs.
     * @param int $minimumMatch Percentage of unmarked clauses to match, from 0 through 100.
     */
    public function search(?string $text, array $fields = [], int $minimumMatch = 100): self
    {
        if ($minimumMatch < 0 || $minimumMatch > 100) {
            throw new InvalidArgumentException('Minimum match must be a percentage from 0 to 100.');
        }

        $queryFields = $this->formatFields($fields);
        $search = SearchText::parse($text);
        $parameters = '{!edismax uf=-* q.op=OR sow=false lowercaseOperators=false qs=0 mm=' . $minimumMatch . '%';
        if ($queryFields !== '') {
            $parameters .= ' qf=' . $this->query->getHelper()->escapeLocalParamValue($queryFields);
        }

        // Solr reads parser-specific local parameters when the top-level parser is Lucene.
        $this->query->addParam('defType', 'lucene');
        $this->query->setQuery($search === '*:*' ? $search : $parameters . '}' . $search);

        return $this;
    }

    public function expr(): FilterExpressionBuilder
    {
        return new FilterExpressionBuilder();
    }

    /**
     * Set a named filter. Reusing a key replaces its expression and keeps its local parameters.
     */
    public function addFilter(string $key, FilterExpression $expression): self
    {
        if (trim($key) === '') {
            throw new InvalidArgumentException('A filter needs a non-empty key.');
        }

        $filter = $this->query->getFilterQuery($key) ?? $this->query->createFilterQuery($key);
        $filter->setQuery((string) $expression);

        return $this;
    }

    public function removeFilter(string $key): self
    {
        $this->query->removeFilterQuery($key);

        return $this;
    }

    public function getQuery(): Query
    {
        return $this->query;
    }

    /** @param array<int|string, string|int|float> $fields */
    private function formatFields(array $fields): string
    {
        $formatted = [];

        foreach ($fields as $key => $value) {
            if (is_int($key) && is_string($value)) {
                $field = FieldName::validate($value);
                $formatted[$field] = $field;
                continue;
            }

            if (!is_string($key) || (!is_int($value) && !is_float($value))) {
                throw new InvalidArgumentException('Search fields must be field names or field => boost pairs.');
            }

            $field = FieldName::validate($key);
            $formatted[$field] = $field . '^' . $this->formatBoost($value);
        }

        return implode(' ', $formatted);
    }

    private function formatBoost(float $boost): string
    {
        // Solr reads qf boosts as Java floats.
        if (!is_finite($boost) || $boost < 1.401_298_464_324_817e-45 || $boost > 3.402_823_466_385_288_6e38) {
            throw new InvalidArgumentException('Search field boosts must be positive, finite 32-bit floats.');
        }

        return (string) $boost;
    }
}
