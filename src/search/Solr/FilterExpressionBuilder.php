<?php

declare(strict_types=1);

namespace Jield\Search\Solr;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use Solarium\Core\Query\Helper;

final readonly class FilterExpressionBuilder
{
    private Helper $helper;

    public function __construct()
    {
        $this->helper = new Helper();
    }

    public function eq(string $field, string|int|float|bool|DateTimeInterface $value): FilterExpression
    {
        return new FilterExpression(FieldName::validate($field) . ':' . $this->formatValue($value));
    }

    /** @param array<array-key, string|int|float|bool|DateTimeInterface> $values */
    public function in(string $field, array $values): FilterExpression
    {
        $field = FieldName::validate($field);
        if ($values === []) {
            return new FilterExpression('(*:* AND NOT *:*)');
        }

        $terms = array_map($this->formatValue(...), $values);

        return new FilterExpression($field . ':(' . implode(' OR ', $terms) . ')');
    }

    /**
     * A null bound means the range is open on that side.
     */
    // Solr allows each endpoint to be inclusive or exclusive independently.
    // @mago-expect lint:no-boolean-flag-parameter(2)
    public function range(
        string $field,
        string|int|float|DateTimeInterface|null $from = null,
        string|int|float|DateTimeInterface|null $to = null,
        bool $includeFrom = true,
        bool $includeTo = true,
    ): FilterExpression {
        $lower = $from === null ? '*' : $this->formatValue($from);
        $upper = $to === null ? '*' : $this->formatValue($to);

        return new FilterExpression(
            FieldName::validate($field)
            . ':'
            . ($includeFrom ? '[' : '{')
            . $lower
            . ' TO '
            . $upper
            . ($includeTo ? ']' : '}'),
        );
    }

    public function exists(string $field): FilterExpression
    {
        return new FilterExpression(FieldName::validate($field) . ':*');
    }

    public function not(FilterExpression $expression): FilterExpression
    {
        return new FilterExpression('(*:* AND NOT (' . (string) $expression . '))');
    }

    public function andX(FilterExpression $first, FilterExpression ...$rest): FilterExpression
    {
        return new FilterExpression('(' . implode(' AND ', [$first, ...$rest]) . ')');
    }

    public function orX(FilterExpression $first, FilterExpression ...$rest): FilterExpression
    {
        return new FilterExpression('(' . implode(' OR ', [$first, ...$rest]) . ')');
    }

    /** Wrap application-owned Solr syntax. */
    public function raw(string $expression): FilterExpression
    {
        if (trim($expression) === '') {
            throw new InvalidArgumentException('A filter expression cannot be empty.');
        }

        return new FilterExpression($expression);
    }

    private function formatValue(string|int|float|bool|DateTimeInterface $value): string
    {
        if ($value instanceof DateTimeInterface) {
            $value = DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s.v\Z');
        }

        if (is_float($value) && !is_finite($value)) {
            throw new InvalidArgumentException('A numeric filter value must be finite.');
        }

        return match (true) {
            is_string($value) => $this->helper->escapePhrase($value),
            is_bool($value) => $value ? 'true' : 'false',
            default => $this->helper->escapeTerm((string) $value),
        };
    }
}
