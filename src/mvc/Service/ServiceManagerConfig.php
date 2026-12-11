<?php

declare(strict_types=1);

namespace Jield\Mvc\Service;

// phpcs:ignore
use Jield\ModuleManager\Listener\ServiceListener;
use Jield\ModuleManager\ModuleManager;
use Jield\Mvc\Factory\EventManagerFactory;
use Jield\Mvc\Factory\ModuleManagerFactory;
use Jield\Mvc\Factory\ServiceListenerFactory;
use Jield\Stdlib\Service;
use Laminas\EventManager\EventManager;
use Laminas\EventManager\EventManagerAwareInterface;
use Laminas\EventManager\EventManagerInterface;
use Laminas\EventManager\SharedEventManager;
use Laminas\EventManager\SharedEventManagerInterface;
use Laminas\ServiceManager\ServiceManager;
use Laminas\Stdlib\ArrayUtils;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

/** @psalm-import-type ServiceManagerConfiguration from \Laminas\ServiceManager\ServiceManager */
class ServiceManagerConfig
{
    /**
     * Default service configuration.
     *
     * In addition to these, the constructor registers several factories and
     * initializers; see that method for details.
     */
    protected array $config = [
        'abstract_factories' => [],
        'aliases' => [
            'EventManagerInterface' => EventManager::class,
            EventManagerInterface::class => 'EventManager',
            ModuleManager::class => 'ModuleManager',
            ServiceListener::class => 'ServiceListener',
            SharedEventManager::class => 'SharedEventManager',
            'SharedEventManagerInterface' => 'SharedEventManager',
            SharedEventManagerInterface::class => 'SharedEventManager',
        ],
        'delegators' => [],
        'factories' => [
            'EventManager' => EventManagerFactory::class,
            'ModuleManager' => ModuleManagerFactory::class,
            'ServiceListener' => ServiceListenerFactory::class,
        ],
        'lazy_services' => [],
        'initializers' => [],
        'invokables' => [],
        'services' => [],
        'shared' => [
            'EventManager' => false,
        ],
    ];

    /**
     * Merges internal arrays with those passed via configuration, and also
     * defines:
     *
     * - factory for the service 'SharedEventManager'.
     * - initializer for EventManagerAwareInterface implementations
     */
    public function __construct(array $config = [])
    {
        $factories = Assert::isArrayAccessible($this->config['factories'] ?? []);
        $factories['ServiceManager'] = static fn(
            ContainerInterface $container,
            string $requestedName,
            ?array $options = null,
        ): ContainerInterface => $container;

        $factories['SharedEventManager'] = static fn(
            ContainerInterface $container,
            string $requestedName,
            ?array $options = null,
        ): SharedEventManager => new SharedEventManager();
        $this->config['factories'] = $factories;

        $this->config['initializers'] = ArrayUtils::merge(
            \Webmozart\Assert\Assert::isArray($this->config['initializers']),
            [
                'EventManagerAwareInitializer' =>
                    /** @throws \Psr\Container\ContainerExceptionInterface */ static function (
                        ContainerInterface $container,
                        mixed $instance,
                    ): void {
                        if (!$instance instanceof EventManagerAwareInterface) {
                            return;
                        }
                        $eventManager = $instance->getEventManager();
                        // If the instance has an EM WITH an SEM composed, do nothing.
                        if ($eventManager->getSharedManager() instanceof SharedEventManagerInterface) {
                            return;
                        }
                        $instance->setEventManager(Service::get(
                            $container,
                            \Laminas\EventManager\EventManagerInterface::class,
                            'EventManager',
                        ));
                    },
            ],
        );

        if ($config !== []) {
            $this->config = ArrayUtils::merge($this->config, $config);
        }
    }

    /**
     * Configure service container.
     *
     * Uses the configuration present in the instance to configure the provided
     * service container.
     *
     * Before doing so, it adds a "service" entry for the ServiceManager class,
     * pointing to the provided service container.
     *
     * @throws \Laminas\ServiceManager\Exception\InvalidServiceException
     */
    public function configureServiceManager(ServiceManager $services): ServiceManager
    {
        $configuredServices = Assert::isArrayAccessible($this->config['services'] ?? []);
        $configuredServices[ServiceManager::class] = $services;
        $this->config['services'] = $configuredServices;

        // This is invoked as part of the bootstrapping process, and requires
        // the ability to override services.
        $services->setAllowOverride(true);
        /** @var ServiceManagerConfiguration $managerConfiguration */
        $managerConfiguration = $this->config;
        $services->configure($managerConfiguration);
        $services->setAllowOverride(false);

        return $services;
    }

    /**
     * Return all service configuration
     */
    public function toArray(): array
    {
        return $this->config;
    }
}
