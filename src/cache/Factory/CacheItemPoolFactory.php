<?php

declare(strict_types=1);

namespace Jield\Cache\Factory;

use Jield\Stdlib\Service;
use Laminas\Cache\Psr\CacheItemPool\CacheItemPoolDecorator;
use Laminas\Cache\Storage\FlushableInterface;
use Laminas\Cache\Storage\StorageInterface;
use Laminas\ServiceManager\Exception\ServiceNotCreatedException;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Override;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Container\ContainerInterface;

use function is_string;
use function sprintf;

final class CacheItemPoolFactory implements FactoryInterface
{
    /** @throws \Psr\Container\ContainerExceptionInterface */
    #[Override]
    public function __invoke(
        ContainerInterface $container,
        string $requestedName,
        ?array $options = null,
    ): CacheItemPoolInterface {
        /** @mago-var mixed $storageService */
        $storageService = Service::config($container)['cache_pools'][$requestedName] ?? null;
        if (!is_string($storageService) || $storageService === '') {
            throw new ServiceNotCreatedException(sprintf(
                'Configure a Laminas storage service for the "%s" pool under "cache_pools".',
                $requestedName,
            ));
        }

        $storage = Service::get($container, StorageInterface::class, $storageService);
        if (!$storage instanceof FlushableInterface) {
            throw new ServiceNotCreatedException(sprintf('Cache storage "%s" must support flushing.', $storageService));
        }

        return new CacheItemPoolDecorator($storage);
    }
}
