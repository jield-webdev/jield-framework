<?php

declare(strict_types=1);

namespace DoctrineORMModule;

use Jield\ModuleManager\Feature\ConfigProviderInterface;
use Jield\ModuleManager\Feature\ControllerProviderInterface;
use Jield\ModuleManager\Feature\DependencyIndicatorInterface;
use Jield\ModuleManager\Feature\InitProviderInterface;
use Jield\ModuleManager\ModuleManagerInterface;
use Laminas\EventManager\EventInterface;
use Webmozart\Assert\Assert;

/**
 * Base module for Doctrine ORM.
 */
final class Module implements
    ControllerProviderInterface,
    ConfigProviderInterface,
    DependencyIndicatorInterface,
    InitProviderInterface
{
    public function init(ModuleManagerInterface $manager): void
    {
        // Initialize the console
        Assert::notNull($manager->getEventManager()->getSharedManager())->attach(
            'doctrine',
            'loadCli.post',
            listener: /** @throws \ReflectionException */ static function (EventInterface $event): void {
                /** @var \Psr\Container\ContainerInterface $services */
                $services = $event->getParam(name: 'ServiceManager');
                /** @var \Symfony\Component\Console\Application $cli */
                $cli = $event->getTarget();
                \Jield\Stdlib\Service::get($services, CliConfigurator::class)->configure($cli);
            },
            priority: 1,
        );
    }

    /**
     * {@inheritDoc}
     *
     * @return array<array-key,mixed>
     */
    public function getConfig(): array
    {
        /** @var array<array-key, mixed> */
        return include __DIR__ . '/../../config/docrine-orm-module/module.config.php';
    }

    /**
     * {@inheritDoc}
     *
     * @return array<array-key,mixed>
     */
    public function getControllerConfig(): array
    {
        /** @var array<array-key, mixed> */
        return include __DIR__ . '/../../config/docrine-orm-module/controllers.config.php';
    }

    /**
     * {@inheritDoc}
     *
     * @return array<string>
     */
    public function getModuleDependencies(): array
    {
        return ['DoctrineModule'];
    }
}
