<?php

declare(strict_types=1);

namespace Jield\Bootstrap5;

use Jield\Bootstrap5\Event\InjectJavascriptAndCss;
use Jield\ModuleManager\Feature\BootstrapListenerInterface;
use Jield\ModuleManager\Feature\ConfigProviderInterface;
use Jield\ModuleManager\Feature\DependencyIndicatorInterface;
use Jield\Stdlib\Service;
use Laminas\EventManager\EventInterface;
use Laminas\ServiceManager\ServiceManager;

final class Module implements ConfigProviderInterface, BootstrapListenerInterface, DependencyIndicatorInterface
{
    public function getConfig(): array
    {
        return new ConfigProvider()();
    }

    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \ReflectionException
     */
    public function onBootstrap(EventInterface $e): void
    {
        /** @var \Jield\Mvc\ApplicationInterface $app */
        $app = $e->getParam(name: 'application');
        /** @var ServiceManager $sm */
        $sm = $app->getServiceManager();

        $setTitle = Service::get($sm, InjectJavascriptAndCss::class);
        $setTitle->attach(events: \Webmozart\Assert\Assert::isInstanceOf(
            $app->getEventManager(),
            \Laminas\EventManager\EventManagerInterface::class,
        ));
    }

    public function getModuleDependencies(): array
    {
        return ['Jield\\Authorize', 'Jield\\AssetMapper'];
    }
}
