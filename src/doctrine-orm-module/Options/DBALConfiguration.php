<?php

declare(strict_types=1);

namespace DoctrineORMModule\Options;

use Laminas\Stdlib\AbstractOptions;

/**
 * Configuration options for a DBAL Connection
 *
 * @template-extends AbstractOptions<mixed>
 */
class DBALConfiguration extends AbstractOptions
{
    /**
     * Set the cache key for the result cache. Cache key
     * is assembled as "doctrine.cache.{key}" and pulled from
     * service locator.
     */
    protected string $resultCache = 'array';

    /**
     * Keys must be the name of the type identifier and value is
     * the class name of the Type
     *
     * @var mixed[]
     */
    protected array $types = [];

    public function setResultCache(string $resultCache): void
    {
        $this->resultCache = $resultCache;
    }

    public function getResultCache(): string
    {
        return 'doctrine.cache.' . $this->resultCache;
    }

    /** @param mixed[] $types */
    public function setTypes(array $types): void
    {
        $this->types = $types;
    }

    /** @return mixed[] */
    public function getTypes(): mixed
    {
        return $this->types;
    }
}
