<?php

declare(strict_types=1);

namespace Jield\ApiTools\Versioning;

use Jield\ModuleManager\Listener\ConfigListener;
use Jield\ModuleManager\ModuleEvent;
use Laminas\EventManager\EventManagerInterface;
use Laminas\EventManager\ListenerAggregateInterface;
use Laminas\EventManager\ListenerAggregateTrait;
use Laminas\Stdlib\ArrayUtils;
use Override;
use Webmozart\Assert\Assert;

use function array_shift;
use function explode;
use function in_array;
use function is_array;
use function is_scalar;
use function strstr;

// Preserve the existing public API and the state and operations that implement it.
// @mago-expect lint:cyclomatic-complexity(1)
class PrototypeRouteListener implements ListenerAggregateInterface
{
    use ListenerAggregateTrait;

    /**
     * Match to prepend to versioned routes.
     */
    protected string $versionRoutePrefix = '[/v:version]';

    /**
     * Constraints to introduce in versioned routes
     */
    /** @var array{defaults: array<string, scalar>, constraints: array<string, string>} */
    protected array $versionRouteOptions = [
        'defaults' => [
            'version' => 1,
        ],
        'constraints' => [
            'version' => '\d+',
        ],
    ];

    /**
     * Attach listener to ModuleEvent::EVENT_MERGE_CONFIG
     *
     * @param int $priority
     */
    #[Override]
    public function attach(EventManagerInterface $events, $priority = 1): void
    {
        $this->listeners[] = $events->attach(
            eventName: ModuleEvent::EVENT_MERGE_CONFIG,
            listener: $this->onMergeConfig(...),
        );
    }

    /**
     * Listen to ModuleEvent::EVENT_MERGE_CONFIG
     *
     * Looks for api-tools-versioning.url and router configuration; if both present,
     * injects the route prototype and adds a chain route to each route listed
     * in the api-tools-versioning.url array.
     */
    public function onMergeConfig(ModuleEvent $e): void
    {
        $configListener = $e->getConfigListener();
        if (!$configListener instanceof ConfigListener) {
            return;
        }

        $config = Assert::isArray($configListener->getMergedConfig(returnConfigAsObject: false));

        // Check for config keys
        if (($config['api-tools-versioning'] ?? null) === null || ($config['router'] ?? null) === null) {
            return;
        }

        $versioning = Assert::isArrayAccessible($config['api-tools-versioning']);
        /** @mago-var mixed $versionedRoutes */
        $versionedRoutes = $versioning['uri'] ?? null;
        if (!is_array($versionedRoutes) || $versionedRoutes === []) {
            return;
        }

        /** @mago-var mixed $defaultVersion */
        $defaultVersion = $versioning['default_version'] ?? null;
        if (is_scalar($defaultVersion)) {
            $this->versionRouteOptions['defaults']['version'] = $defaultVersion;
        }

        // Pre-process the route list to strip out duplicates (often a result of specifying nested routes).
        $routes = array_map(Assert::string(...), $versionedRoutes);
        $filtered = [];
        foreach ($routes as $route) {
            if (strstr(haystack: $route, needle: '/')) {
                $temp = explode(separator: '/', string: $route, limit: 2);
                $route = array_shift(array: $temp);
            }

            if (in_array(needle: $route, haystack: $filtered, strict: true)) {
                continue;
            }

            $filtered[] = $route;
        }

        $router = Assert::isArrayAccessible($config['router']);
        $routes = Assert::isArrayAccessible($router['routes'] ?? []);
        foreach ($filtered as $routeName) {
            if (($routes[$routeName] ?? null) === null) {
                continue;
            }

            $route = Assert::isArrayAccessible($routes[$routeName]);
            $options = Assert::isArray($route['options']);
            /** @mago-var mixed $pattern */
            $pattern = $options['route'];
            $pattern = (string) ($pattern instanceof \Stringable ? $pattern : Assert::nullOrScalar($pattern));
            if (!str_contains($pattern, $this->versionRoutePrefix)) {
                $options['route'] = $this->versionRoutePrefix . $pattern;
            }

            $routeVersion = $this->versionRouteOptions;
            if (($defaultVersion[$routeName] ?? null) !== null) {
                $routeVersion['defaults']['version'] = $defaultVersion[$routeName];
            }

            $route['options'] = ArrayUtils::merge($options, $routeVersion);
            $routes[$routeName] = $route;
        }

        $router['routes'] = $routes;
        $config['router'] = $router;
        // Reset merged config
        $configListener->setMergedConfig(config: $config);
    }
}
