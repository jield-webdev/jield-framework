<?php

declare(strict_types=1);

namespace Jield\AssetManager\Service;

use Assetic\Cache\FilesystemCache;
use Assetic\Contracts\Cache\CacheInterface;
use Jield\AssetManager\Asset\AssetCache;
use Jield\AssetManager\Asset\AssetInterface;
use Jield\AssetManager\Cache\FilePathCache;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

/**
 * Asset Cache Manager.  Sets asset cache based on configuration.
 */
// Preserve the existing public API and the state and operations that implement it.
// @mago-expect lint:cyclomatic-complexity(1)
class AssetCacheManager
{
    /**
     * Construct the AssetCacheManager
     */
    public function __construct(
        protected ContainerInterface $container,
        protected array $config = [],
    ) {
    }

    /**
     * Set the cache (if any) on the asset, and return the new AssetCache.
     *
     * @param string $path Path to asset
     * @param AssetInterface $asset Assetic Asset Interface
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \ReflectionException
     */
    public function setCache(string $path, AssetInterface $asset): AssetInterface|AssetCache
    {
        /** @mago-var mixed $provider */
        $provider = $this->getProvider(path: $path);

        if (!$provider instanceof CacheInterface) {
            return $asset;
        }

        $assetCache = new AssetCache(asset: $asset, cache: $provider);
        $assetCache->setMimetype(mimetype: $asset->getMimeType());

        return $assetCache;
    }

    /**
     * Get the cache provider.  First checks to see if the provider is callable,
     * then will attempt to get it from the service locator, finally will fallback
     * to a class mapper.
     *
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \ReflectionException
     */
    private function getProvider(string $path)
    {
        $cacheProvider = $this->getCacheProviderConfig(path: $path);

        if (!$cacheProvider) {
            return null;
        }

        if (is_string(value: $cacheProvider['cache']) && $this->container->has($cacheProvider['cache'])) {
            return $this->container->get($cacheProvider['cache']);
        }

        // Left here for BC.  Please consider defining a ZF2 service instead.
        if (is_callable(value: $cacheProvider['cache'])) {
            return call_user_func($cacheProvider['cache'], $path);
        }

        $dir = '';
        /** @mago-var mixed $class */
        $class = $cacheProvider['cache'];

        if (!!($cacheProvider['options']['dir'] ?? null)) {
            /** @mago-var mixed $dir */
            $dir = $cacheProvider['options']['dir'];
        }

        $class = $this->classMapper(class: \Webmozart\Assert\Assert::string($class));
        $cacheClass = new \ReflectionClass(Assert::classExists($class));
        return $cacheClass->newInstanceArgs($cacheClass->getConstructor() === null ? [] : [$dir, $path]);
    }

    /**
     * Get the cache provider config.  Use default values if defined.
     *
     * @param $path
     *
     * @return null|array Cache config definition.  Returns null if not found in
     *                    config.
     */
    private function getCacheProviderConfig($path): ?array
    {
        $cacheProvider = null;

        if (!!($this->config[$path] ?? null) && !!($this->config[$path]['cache'] ?? null)) {
            $cacheProvider = $this->config[$path];
        }

        if (!$cacheProvider && !!($this->config['default'] ?? null) && !!($this->config['default']['cache'] ?? null)) {
            $cacheProvider = $this->config['default'];
        }

        return $cacheProvider;
    }

    /**
     * Class mapper to provide backwards compatibility
     */
    private function classMapper(string $class): string
    {
        $classToCheck = $class;
        $classToCheck .= str_ends_with(haystack: $class, needle: 'Cache') ? '' : 'Cache';

        return match ($classToCheck) {
            'FilesystemCache' => FilesystemCache::class,
            'FilePathCache' => FilePathCache::class,
            default => $class,
        };
    }
}
