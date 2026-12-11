<?php

declare(strict_types=1);

use Jield\Mvc\Navigation as JieldNavigation;
use Laminas\Navigation as LaminasNavigation;
use Laminas\Navigation\Page\AbstractPage;

// The Doctrine launcher can supply the autoloader path from the application's Composer proxy.
$autoload = $jieldComposerAutoloadPath ?? __DIR__ . '/vendor/autoload.php';
if (!is_file($autoload)) {
    // When installed as vendor/jield/framework, use the application's dependencies.
    $autoload = dirname(__DIR__, 2) . '/autoload.php';
}
$loader = require $autoload;
// The framework's dependency versions take precedence over application transitive dependencies.
$loader->unregister();
$loader->register(prepend: true);

if (!class_exists(\Laminas\Stdlib\SplPriorityQueue::class, false)) {
    class_alias(\Jield\Stdlib\SplPriorityQueue::class, \Laminas\Stdlib\SplPriorityQueue::class);
}

// Navigation still uses the mutable MVC route-match contract.
if (!class_exists(\Laminas\Router\RouteMatch::class, false)) {
    class_alias(\Jield\Mvc\Router\RouteMatch::class, \Laminas\Router\RouteMatch::class);
}

// Laminas Navigation still registers factories that implement removed Service Manager interfaces.
// Remove these aliases when laminas-navigation supports Service Manager 4.
foreach (
    [
        LaminasNavigation\Service\NavigationAbstractServiceFactory::class =>
            JieldNavigation\Service\NavigationAbstractServiceFactory::class,
        LaminasNavigation\Service\DefaultNavigationFactory::class         =>
            JieldNavigation\Service\DefaultNavigationFactory::class,
        LaminasNavigation\View\ViewHelperManagerDelegatorFactory::class   =>
            JieldNavigation\View\ViewHelperManagerDelegatorFactory::class,
    ] as $laminasFactory => $jieldFactory
) {
    if (!class_exists($laminasFactory, false)) {
        class_alias($jieldFactory, $laminasFactory);
    }
}

AbstractPage::addFactory(static function (array $options): ?AbstractPage {
    if (isset($options['route']) || isset($options['controller']) || isset($options['action'])) {
        return new JieldNavigation\MvcPage($options);
    }
    return null;
});

return $loader;
