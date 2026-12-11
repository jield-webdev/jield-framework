<?php

declare(strict_types=1);

namespace Jield\Mvc\Router;

use Webmozart\Assert\Assert;

use function is_bool;
use function is_scalar;
use function is_string;

final class RouteParameters
{
    /**
     * Extract URL parameters from page or route match data that can also contain application metadata.
     *
     * @return array<string, int|float|string|null>
     */
    public static function filter(array $params): array
    {
        /** @mago-var mixed $value */
        foreach ($params as $name => $value) {
            if (is_string($name) && self::isRouteValue($value)) {
                continue;
            }
            unset($params[$name]);
        }

        /** @var array<string, int|float|string|null> $params */
        return $params;
    }

    /**
     * @phpstan-assert array<string, int|float|string|null> $params
     * @psalm-assert array<string, int|float|string|null> $params
     */
    public static function assertValid(array $params): void
    {
        /** @mago-var mixed $value */
        foreach ($params as $name => $value) {
            Assert::true(
                is_string($name) && self::isRouteValue($value),
                'Route parameters must have string names and string, integer, float, or null values.',
            );
        }
    }

    private static function isRouteValue(mixed $value): bool
    {
        return $value === null || (is_scalar($value) && !is_bool($value));
    }
}
