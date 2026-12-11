<?php

declare(strict_types=1);

namespace Jield\Mvc\View\Http;

use ArrayAccess;
use Jield\Mvc\MvcEvent;
use Jield\Stdlib\Service;
use Laminas\EventManager\AbstractListenerAggregate;
use Laminas\EventManager\EventManager;
use Laminas\EventManager\EventManagerInterface;
use Laminas\EventManager\ListenerAggregateInterface;
use Laminas\Stdlib\DispatchableInterface;
use Laminas\View\Helper\ViewModel;
use Laminas\View\HelperPluginManager;
use Laminas\View\Model\ModelInterface;
use Laminas\View\View;
use Psr\Container\ContainerInterface;
use Traversable;
use Webmozart\Assert\Assert;

use function is_array;
use function is_string;

/**
 * Prepares the view layer
 *
 * Instantiates and configures all classes related to the view layer, including
 * the renderer (and its associated resolver(s) and helper manager), the view
 * object (and its associated rendering strategies), and the various MVC
 * strategies and listeners.
 *
 * Defines and manages the following services:
 *
 * - ViewHelperManager (also aliased to Laminas\View\HelperPluginManager)
 * - ViewTemplateMapResolver (also aliased to Laminas\View\Resolver\TemplateMapResolver)
 * - ViewTemplatePathStack (also aliased to Laminas\View\Resolver\TemplatePathStack)
 * - ViewResolver (also aliased to Laminas\View\Resolver\AggregateResolver and ResolverInterface)
 * - ViewRenderer (also aliased to Jield\Mvc\View\Renderer\PhpRenderer and RendererInterface)
 * - ViewPhpRendererStrategy (also aliased to Laminas\View\Strategy\PhpRendererStrategy)
 * - View (also aliased to Laminas\View\View)
 * - DefaultRenderingStrategy (also aliased to Jield\Mvc\View\Http\DefaultRenderingStrategy)
 * - ExceptionStrategy (also aliased to Jield\Mvc\View\Http\ExceptionStrategy)
 * - RouteNotFoundStrategy (also aliased to Jield\Mvc\View\Http\RouteNotFoundStrategy and 404Strategy)
 * - ViewModel
 */
// Preserve the existing public API and the state and operations that implement it.
// @mago-expect lint:cyclomatic-complexity(1)
class ViewManager extends AbstractListenerAggregate
{
    protected array|ArrayAccess $config;

    protected MvcEvent $event;

    protected ContainerInterface $services;

    protected ?View $view = null;
    protected ?ModelInterface $viewModel = null;

    /**
     * {@inheritDoc}
     */
    public function attach(EventManagerInterface $events, $priority = 1): void
    {
        $this->listeners[] = $events->attach(
            eventName: MvcEvent::EVENT_BOOTSTRAP,
            listener: $this->onBootstrap(...),
            priority: 10_000,
        );
    }

    /**
     * Prepares the view layer
     *
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \ReflectionException
     */
    public function onBootstrap(MvcEvent $event): void
    {
        $application = $event->getApplication();
        $services = Assert::notNull($application)->getServiceManager();
        /** @mago-var mixed $config */
        $config = $services->get('config');
        $events = Assert::notNull($application)->getEventManager();
        $sharedEvents = $events->getSharedManager();

        $this->config =
            ($config['view_manager'] ?? null) !== null
            && (is_array($config['view_manager']) || $config['view_manager'] instanceof ArrayAccess)
                ? $config['view_manager']
                : [];
        $this->services = $services;
        $this->event = $event;

        /** @var \Laminas\EventManager\ListenerAggregateInterface $routeNotFoundStrategy */
        $routeNotFoundStrategy = $services->get('HttpRouteNotFoundStrategy');
        /** @var \Laminas\EventManager\ListenerAggregateInterface $exceptionStrategy */
        $exceptionStrategy = $services->get('HttpExceptionStrategy');
        /** @var \Laminas\EventManager\ListenerAggregateInterface $mvcRenderingStrategy */
        $mvcRenderingStrategy = $services->get('HttpDefaultRenderingStrategy');

        $this->injectViewModelIntoPlugin();

        $injectTemplateListener = Service::get($services, InjectTemplateListener::class);
        $createViewModelListener = new CreateViewModelListener();
        $injectViewModelListener = new InjectViewModelListener();

        $this->registerMvcRenderingStrategies($events);
        $this->registerViewStrategies(Assert::isInstanceOf($events, \Laminas\EventManager\EventManager::class));

        $routeNotFoundStrategy->attach($events);
        $exceptionStrategy->attach($events);
        $events->attach(
            eventName: MvcEvent::EVENT_DISPATCH_ERROR,
            listener: $injectViewModelListener->injectViewModel(...),
            priority: -100,
        );
        $events->attach(
            eventName: MvcEvent::EVENT_RENDER_ERROR,
            listener: $injectViewModelListener->injectViewModel(...),
            priority: -100,
        );
        $mvcRenderingStrategy->attach($events);

        Assert::notNull($sharedEvents)->attach(
            DispatchableInterface::class,
            MvcEvent::EVENT_DISPATCH,
            listener: $createViewModelListener->createViewModelFromArray(...),
            priority: -80,
        );
        Assert::notNull($sharedEvents)->attach(
            DispatchableInterface::class,
            MvcEvent::EVENT_DISPATCH,
            listener: Assert::isCallable([$routeNotFoundStrategy, 'prepareNotFoundViewModel']),
            priority: -90,
        );
        Assert::notNull($sharedEvents)->attach(
            DispatchableInterface::class,
            MvcEvent::EVENT_DISPATCH,
            listener: $createViewModelListener->createViewModelFromNull(...),
            priority: -80,
        );
        Assert::notNull($sharedEvents)->attach(
            DispatchableInterface::class,
            MvcEvent::EVENT_DISPATCH,
            listener: $injectTemplateListener->injectTemplate(...),
            priority: -90,
        );
        Assert::notNull($sharedEvents)->attach(
            DispatchableInterface::class,
            MvcEvent::EVENT_DISPATCH,
            listener: $injectViewModelListener->injectViewModel(...),
            priority: -100,
        );
    }

    /**
     * Retrieves the View instance
     *
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function getView(): View
    {
        if ($this->view) {
            return $this->view;
        }

        $this->view = Service::get($this->services, View::class);
        return $this->view;
    }

    /**
     * Configures the MvcEvent view model to ensure it has the template injected
     *
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \ReflectionException
     */
    public function getViewModel(): ModelInterface
    {
        if ($this->viewModel) {
            return $this->viewModel;
        }

        $model = $this->event->getViewModel();
        $this->viewModel = $model;
        /** @var DefaultRenderingStrategy $strategy */
        $strategy = $this->services->get('HttpDefaultRenderingStrategy');
        $layoutTemplate = $strategy->getLayoutTemplate();
        $model->setTemplate(Assert::stringNotEmpty($layoutTemplate));

        return $this->viewModel;
    }

    /**
     * Register additional mvc rendering strategies
     *
     * If there is a "mvc_strategies" key of the view manager configuration, loop
     * through it. Pull each as a service from the service manager, and, if it
     * is a ListenerAggregate, attach it to the view, at priority 100. This
     * latter allows each to trigger before the default mvc rendering strategy,
     * and for them to trigger in the order they are registered.
     *
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    protected function registerMvcRenderingStrategies(EventManagerInterface $events): void
    {
        if (($this->config['mvc_strategies'] ?? null) === null) {
            return;
        }
        /** @mago-var mixed $mvcStrategies */
        $mvcStrategies = $this->config['mvc_strategies'];
        if (is_string($mvcStrategies)) {
            $mvcStrategies = [$mvcStrategies];
        }
        if (!is_array($mvcStrategies) && !$mvcStrategies instanceof Traversable) {
            return;
        }

        /** @mago-var mixed $mvcStrategy */
        foreach ($mvcStrategies as $mvcStrategy) {
            if (!is_string($mvcStrategy)) {
                continue;
            }

            /** @mago-var mixed $listener */
            $listener = $this->services->get($mvcStrategy);
            if ($listener instanceof ListenerAggregateInterface) {
                $listener->attach(events: $events, priority: 100);
            }
        }
    }

    /**
     * Register additional view strategies
     *
     * If there is a "strategies" key of the view manager configuration, loop
     * through it. Pull each as a service from the service manager, and, if it
     * is a ListenerAggregate, attach it to the view, at priority 100. This
     * latter allows each to trigger before the default strategy, and for them
     * to trigger in the order they are registered.
     *
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    protected function registerViewStrategies(EventManager $events): void
    {
        if (($this->config['strategies'] ?? null) === null) {
            return;
        }
        /** @mago-var mixed $strategies */
        $strategies = $this->config['strategies'];
        if (is_string($strategies)) {
            $strategies = [$strategies];
        }
        if (!is_array($strategies) && !$strategies instanceof Traversable) {
            return;
        }

        $view = $this->getView();

        /** @mago-var mixed $strategy */
        foreach ($strategies as $strategy) {
            if (!is_string($strategy)) {
                continue;
            }

            /** @mago-var mixed $listener */
            $listener = $this->services->get($strategy);
            if ($listener instanceof ListenerAggregateInterface) {
                $listener->attach(events: $events, priority: 100);
            }
        }
    }

    /**
     * Injects the ViewModel view helper with the root view model.
     *
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \ReflectionException
     */
    private function injectViewModelIntoPlugin(): void
    {
        $model = $this->getViewModel();
        $plugins = Service::get($this->services, HelperPluginManager::class, 'ViewHelperManager');
        $plugin = Service::get($plugins, ViewModel::class, 'viewmodel');
        $plugin->setRoot($model);
    }
}
