<?php

declare(strict_types=1);

namespace Jield\Cache\Factory;

use Jield\Stdlib\Service;
use Laminas\Cache\Service\StorageAdapterFactoryInterface;
use Laminas\Cache\Storage\StorageInterface;
use Laminas\ServiceManager\Exception\ServiceNotCreatedException;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Override;
use Psr\Container\ContainerInterface;

use function is_array;

final class StorageFactory implements FactoryInterface
{
    /** @throws \Psr\Container\ContainerExceptionInterface */
    #[Override]
    public function __invoke(
        ContainerInterface $container,
        string $requestedName,
        ?array $options = null,
    ): StorageInterface {
        /** @mago-var mixed $configuration */
        $configuration = Service::config($container)['cache'] ?? null;
        if (!is_array($configuration)) {
            throw new ServiceNotCreatedException('Configure the default Laminas storage adapter under "cache".');
        }

        $factory = Service::get($container, StorageAdapterFactoryInterface::class);
        $factory->assertValidConfigurationStructure($configuration);

        return $factory->createFromArrayConfiguration($configuration);
    }
}
