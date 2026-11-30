<?php

declare(strict_types=1);

namespace Jield\Bootstrap5\View\Helper;

use InvalidArgumentException;
use Jield\Bootstrap5\View\Helper\Navigation\FluentMenu;
use Jield\Bootstrap5\View\Helper\Navigation\Menu;
use Jield\Mvc\View\Renderer\PhpRenderer;
use Jield\Stdlib\Service;
use Jield\Stdlib\Value;
use Laminas\Navigation\AbstractContainer;
use Laminas\Navigation\Navigation as NavigationContainer;
use Laminas\View\HelperPluginManager;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

use function is_string;

final class Navigation
{
    private ?AbstractContainer $container = null;

    public function __construct(
        private readonly Menu $menuHelper,
        private readonly ContainerInterface $services,
    ) {
    }

    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function __invoke(AbstractContainer|string|null $container = null): self
    {
        $this->container = $this->resolveContainer($container);

        return $this;
    }

    /**
     * Render a bootstrap5 menu for the resolved navigation container.
     *
     * @param array<string, mixed> $options
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \Exception
     */
    public function menu(AbstractContainer|string|null $container = null, array $options = []): string
    {
        $resolved = $this->resolveContainer($container ?? $this->container);
        if ($resolved === null) {
            throw new InvalidArgumentException('No navigation container available to render.');
        }

        return ($this->menuHelper)($resolved, $options);
    }

    /**
     * Return the Bootstrap menu helper for templates that configure it through setters.
     *
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function lbs5menu(AbstractContainer|string|null $container = null): FluentMenu
    {
        $menu = new FluentMenu($this->menuHelper);
        $menu->setServiceLocator($this->services);
        $menu->setContainer($this->resolveContainer($container ?? $this->container));

        if ($this->services->has(PhpRenderer::class)) {
            $menu->setView(Service::get($this->services, PhpRenderer::class));
        }

        return $menu;
    }

    /**
     * Forward other navigation helpers, such as breadcrumbs, to MVC navigation.
     *
     * @param array<int, mixed> $arguments
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \ReflectionException
     */
    public function __call(string $name, array $arguments): mixed
    {
        $proxy = Service::get($this->services, HelperPluginManager::class, 'ViewHelperManager')->get('navigation');
        $proxy = Assert::isInstanceOf($proxy, \Jield\Mvc\Navigation\View\Navigation::class);
        $proxy($this->resolveContainer($this->container));

        return Value::call($proxy, $name, $arguments);
    }

    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    private function resolveContainer(AbstractContainer|string|null $container): ?AbstractContainer
    {
        if ($container instanceof AbstractContainer) {
            return $container;
        }

        if (is_string($container)) {
            return Value::nullableInstance(
                $this->services->get($container),
                \Laminas\Navigation\AbstractContainer::class,
            );
        }

        if ($this->services->has('navigation')) {
            return Value::nullableInstance(
                $this->services->get('navigation'),
                \Laminas\Navigation\AbstractContainer::class,
            );
        }

        if ($this->services->has(NavigationContainer::class)) {
            return Service::get($this->services, NavigationContainer::class);
        }

        if ($this->services->has('Navigation')) {
            return Value::nullableInstance(
                $this->services->get('Navigation'),
                \Laminas\Navigation\AbstractContainer::class,
            );
        }

        return null;
    }
}
