<?php

declare(strict_types=1);

namespace DoctrineModule\ServiceFactory;

use Laminas\ServiceManager\Exception\ServiceNotFoundException;
use Laminas\ServiceManager\Factory\AbstractFactoryInterface;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

use function preg_match;

/**
 * Abstract service factory capable of instantiating services whose names match the
 * pattern <code>doctrine.$serviceType.$serviceName</doctrine>
 */
final class AbstractDoctrineServiceFactory implements AbstractFactoryInterface
{
    /**
     * {@inheritDoc}
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function canCreate(ContainerInterface $container, $requestedName): bool
    {
        return $this->getFactoryMapping(serviceLocator: $container, name: $requestedName) !== false;
    }

    /**
     * {@inheritDoc}
     * @throws \ReflectionException
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): mixed
    {
        $mappings = $this->getFactoryMapping(serviceLocator: $container, name: $requestedName);

        if (!is_array($mappings)) {
            throw new ServiceNotFoundException();
        }

        /** @mago-var mixed $factoryClass */
        $factoryClass = $mappings['factoryClass'];
        $class = new \ReflectionClass(Assert::objectish($factoryClass));
        $factory = $class->newInstanceArgs($class->getConstructor() === null ? [] : [$mappings['serviceName']]);
        return Assert::isCallable($factory)($container, $requestedName);
    }

    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    private function getFactoryMapping(ContainerInterface $serviceLocator, string $name): array|bool
    {
        $matches = [];

        if (
            !preg_match(
                pattern: '/^doctrine\.((?<mappingType>orm|odm)\.|)(?<serviceType>[a-z0-9_]+)\.(?<serviceName>[a-z0-9_]+)$/',
                subject: $name,
                matches: $matches,
            )
        ) {
            return false;
        }

        /** @mago-var mixed $config */
        $config = $serviceLocator->get('config');
        $mappingType = $matches['mappingType'];
        $serviceType = $matches['serviceType'];
        $serviceName = $matches['serviceName'];

        if ($mappingType === '') {
            if (
                ($config['doctrine_factories'][$serviceType] ?? null) === null
                || ($config['doctrine'][$serviceType][$serviceName] ?? null) === null
            ) {
                return false;
            }

            return [
                'serviceType' => $serviceType,
                'serviceName' => $serviceName,
                'factoryClass' => $config['doctrine_factories'][$serviceType],
            ];
        }

        if (
            !(
                ($config['doctrine_factories'][$mappingType][$serviceType] ?? null) !== null
                && ($config['doctrine'][$mappingType][$serviceType][$serviceName] ?? null) !== null
            )
        ) {
            return false;
        }

        return [
            'serviceType' => $serviceType,
            'serviceName' => $serviceName,
            'factoryClass' => $config['doctrine_factories'][$mappingType][$serviceType],
        ];
    }
}
