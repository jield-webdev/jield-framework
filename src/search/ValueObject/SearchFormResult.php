<?php

declare(strict_types=1);

namespace Jield\Search\ValueObject;

use Doctrine\Common\Collections\Order;
use Exception;
use Jield\Stdlib\ArrayValue;
use Webmozart\Assert\Assert;

use function array_key_exists;
use function base64_decode;
use function base64_encode;
use function in_array;
use function strtoupper;

// Preserve the existing public API and the state and operations that implement it.
// @mago-expect lint:cyclomatic-complexity(1)
// @mago-expect lint:too-many-methods(1)
final class SearchFormResult
{
    // Preserve the existing parameter contract used by callers and inherited interfaces.
    // @mago-expect lint:excessive-parameter-list(1)
    public function __construct(
        private string $order = '',
        private string $direction = Order::Ascending->value,
        private ?string $query = null,
        private array $filter = [],
        private array $facet = [],
        private DateInterval $dateInterval = new DateInterval(),
    ) {
    }

    /**
     * @param array{
     *     order?: string|null,
     *     direction?: string|null,
     *     query?: string|null,
     *     filter?: array|null,
     *     facet?: array|null,
     *     dateInterval?: string|null,
     *     ...
     * } $params
     */
    public static function fromArray(array $params): SearchFormResult
    {
        $query = $params['query'] ?? null;

        return new self(
            order: $params['order'] ?? 'default',
            direction: $params['direction'] ?? Order::Ascending->value,
            query: $query === null ? null : trim($query),
            filter: $params['filter'] ?? [],
            facet: $params['facet'] ?? [],
            dateInterval: DateInterval::fromValue(value: $params['dateInterval'] ?? ''),
        );
    }

    public function updateFromEncodedFilter(string $encodedFilter): SearchFormResult
    {
        try {
            $filter = ArrayValue::from(json_decode(
                json: Assert::string(base64_decode(string: $encodedFilter, strict: true)),
                associative: true,
            ));
        } catch (Exception) {
            $filter = [];
        }

        $this->filter = ArrayValue::from($filter['filter'] ?? []);
        $this->facet = ArrayValue::from($filter['facet'] ?? []);
        $this->dateInterval = DateInterval::fromValue(value: Assert::string($filter['dateInterval'] ?? ''));
        $this->query = Assert::nullOrString($filter['query'] ?? null);

        return $this;
    }

    public function setQuery(?string $query): SearchFormResult
    {
        $this->query = $query;
        return $this;
    }

    public function setFilter(array $filter): SearchFormResult
    {
        $this->filter = $filter;
        return $this;
    }

    public function getHash(): string
    {
        return base64_encode(string: Assert::string(json_encode(value: $this->toArray())));
    }

    public function toArray(): array
    {
        return [
            'order' => $this->order,
            'direction' => $this->direction,
            'query' => $this->query,
            'filter' => $this->filter,
            'facet' => $this->facet,
            'dateInterval' => $this->dateInterval->toValue(),
        ];
    }

    public function getFilter(): array
    {
        return $this->filter;
    }

    public function getFilterByKey(string $key, $default = []): mixed
    {
        return $this->filter[$key] ?? $default;
    }

    // Preserve the existing parameter contract used by callers and inherited interfaces.
    // @mago-expect lint:no-boolean-flag-parameter(1)
    public function setFilterByKey(string $key, mixed $value, bool $force = false): SearchFormResult
    {
        //Only set the value when we force it or when it does not exist
        if ($force || !array_key_exists(key: $key, array: $this->filter)) {
            $this->filter[$key] = $value;
        }

        return $this;
    }

    // Preserve the existing parameter contract used by callers and inherited interfaces.
    // @mago-expect lint:no-boolean-flag-parameter(1)
    public function setFacetByKey(string $key, mixed $value, bool $force = false): SearchFormResult
    {
        //Only set the value when we force it or when it does not exist
        if ($force || !array_key_exists(key: $key, array: $this->facet)) {
            $facet = Assert::isArrayAccessible($this->facet[$key] ?? []);
            $facet['values'] = $value;
            $this->facet[$key] = $facet;
        }

        return $this;
    }

    public function hasFilterByKey(string $key): bool
    {
        return (
            array_key_exists(key: $key, array: $this->filter)
            && '' !== $this->filter[$key]
            && null !== $this->filter[$key]
            && [] !== $this->filter[$key]
        );
    }

    public function hasQuery(): bool
    {
        return !!($this->query ?? null);
    }

    public function hasDefaultOrder(): bool
    {
        return $this->order === 'default';
    }

    public function getOrder(): string
    {
        return $this->order;
    }

    public function setDirection(string $direction): SearchFormResult
    {
        $this->direction = strtoupper(string: $direction);
        return $this;
    }

    public function setOrder(string $order): SearchFormResult
    {
        $this->order = $order;
        return $this;
    }

    public function setFacet(array $facet): SearchFormResult
    {
        $this->facet = $facet;
        return $this;
    }

    public function getFacet(): array
    {
        return $this->facet;
    }

    public function getDirection(): string
    {
        $direction = strtoupper(string: $this->direction);

        if (
            !in_array(needle: $direction, haystack: [Order::Ascending->value, Order::Descending->value], strict: true)
        ) {
            return Order::Descending->value;
        }

        return $direction;
    }

    public function addFilters(array $filters): SearchFormResult
    {
        /** @mago-var mixed $value */
        foreach ($filters as $key => $value) {
            $this->addFilter(key: Assert::string($key), value: $value);
        }

        return $this;
    }

    public function addFilter(string $key, mixed $value): SearchFormResult
    {
        if (array_key_exists(key: $key, array: $this->filter)) {
            /** @mago-var mixed $existing */
            $existing = $this->filter[$key];
            $this->filter[$key] = is_array($existing) && is_array($value)
                ? $existing + $value
                : Assert::numeric($existing) + Assert::numeric($value);
            return $this;
        }
        $this->filter[$key] = $value;
        return $this;
    }

    public function getDateInterval(): DateInterval
    {
        return $this->dateInterval;
    }

    public function setDateInterval(DateInterval $dateInterval): SearchFormResult
    {
        $this->dateInterval = $dateInterval;
        return $this;
    }

    public function getQuery(): ?string
    {
        return $this->query;
    }
}
