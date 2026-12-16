<?php

declare(strict_types=1);

namespace DoctrineORMModule\Service;

use Doctrine\ORM\Cache\CacheConfiguration;
use Doctrine\ORM\Cache\DefaultCacheFactory;
use Doctrine\ORM\Cache\RegionsConfiguration;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Internal\Hydration\AbstractHydrator;
use Doctrine\ORM\Mapping\EntityListenerResolver;
use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\Filter\SQLFilter;
use DoctrineORMModule\Options\Configuration as DoctrineORMModuleConfiguration;
use DoctrineORMModule\Service\DBALConfigurationFactory as DoctrineConfigurationFactory;
use Laminas\ServiceManager\Exception\InvalidArgumentException;
use Laminas\ServiceManager\Exception\ServiceNotCreatedException;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

use function is_string;
use function sprintf;

// Preserve the existing public API and the state and operations that implement it.
// @mago-expect lint:cyclomatic-complexity(1)
// @mago-expect lint:kan-defect(1)
final class ConfigurationFactory extends DoctrineConfigurationFactory
{
    /** @return array<string, class-string<FunctionNode>|callable(string): FunctionNode> */
    private function dqlFunctions(array $functions): array
    {
        $result = [];
        /** @mago-var mixed $function */
        foreach ($functions as $name => $function) {
            $name = Assert::string($name);
            if (is_string($function) && !is_callable($function)) {
                Assert::isAOf($function, FunctionNode::class);
                $result[$name] = $function;
                continue;
            }
            $callback = Assert::isCallable($function);
            $result[$name] = static fn(string $name): FunctionNode => Assert::isInstanceOf(
                $callback($name),
                \Doctrine\ORM\Query\AST\Functions\FunctionNode::class,
            );
        }
        return $result;
    }

    /**
     * @throws \RuntimeException
     * @throws \Doctrine\DBAL\Exception
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \ReflectionException
     */
    // Keep the coordinated parsing or rendering steps of this compatibility method together.
    // @mago-expect lint:halstead(1)
    public function __invoke(
        ContainerInterface $container,
        string $requestedName,
        ?array $options = null,
    ): Configuration {
        $options = $this->getOptions(container: $container);
        $config = new Configuration();
        $config->enableNativeLazyObjects(true);

        $config->setAutoGenerateProxyClasses(autoGenerate: $options->getGenerateProxies());
        $config->setProxyDir(dir: $options->getProxyDir());
        $config->setProxyNamespace(ns: $options->getProxyNamespace());

        $namespaces = [];
        /** @mago-var mixed $namespace */
        foreach ($options->getEntityNamespaces() as $alias => $namespace) {
            $namespaces[Assert::string($alias)] = Assert::string($namespace);
        }
        $config->setEntityNamespaces(entityNamespaces: $namespaces);

        $config->setCustomDatetimeFunctions(functions: $this->dqlFunctions($options->getDatetimeFunctions()));
        $config->setCustomStringFunctions(functions: $this->dqlFunctions($options->getStringFunctions()));
        foreach ($this->dqlFunctions($options->getNumericFunctions()) as $name => $function) {
            $config->addCustomNumericFunction($name, $function);
        }

        if ($options->getClassMetadataFactoryName() !== null) {
            $config->setClassMetadataFactoryName(Assert::classExists($options->getClassMetadataFactoryName()));
        }

        if ($options->getNamedQueries() !== [] || $options->getNamedNativeQueries() !== []) {
            throw new ServiceNotCreatedException(
                'Doctrine ORM no longer supports named queries; configure queries in repositories instead.',
            );
        }

        /** @mago-var mixed $hydrator */
        foreach ($options->getCustomHydrationModes() as $modeName => $hydrator) {
            Assert::string($hydrator);
            Assert::isAOf($hydrator, AbstractHydrator::class);
            $config->addCustomHydrationMode(modeName: Assert::string($modeName), hydrator: $hydrator);
        }

        /** @mago-var mixed $class */
        foreach ($options->getFilters() as $name => $class) {
            Assert::string($class);
            Assert::isAOf($class, SQLFilter::class);
            $config->addFilter(name: Assert::string($name), className: $class);
        }

        $config->setMetadataCache(Assert::isInstanceOf(
            $container->get($options->getMetadataCache()),
            \Psr\Cache\CacheItemPoolInterface::class,
        ));
        $config->setQueryCache(Assert::isInstanceOf(
            $container->get($options->getQueryCache()),
            \Psr\Cache\CacheItemPoolInterface::class,
        ));
        $config->setResultCache(Assert::isInstanceOf(
            $container->get($options->getResultCache()),
            \Psr\Cache\CacheItemPoolInterface::class,
        ));
        $config->setHydrationCache(Assert::isInstanceOf(
            $container->get($options->getHydrationCache()),
            \Psr\Cache\CacheItemPoolInterface::class,
        ));
        $config->setMetadataDriverImpl(driverImpl: Assert::isInstanceOf(
            $container->get($options->getDriver()),
            \Doctrine\Persistence\Mapping\Driver\MappingDriver::class,
        ));

        $namingStrategy = $options->getNamingStrategy();
        if ($namingStrategy) {
            // These alternatives are mutually exclusive; the following code consumes the selected state.
            // @mago-expect lint:no-else-clause(1)
            if (is_string(value: $namingStrategy)) {
                if (!$container->has($namingStrategy)) {
                    throw new InvalidArgumentException(message: sprintf(
                        'Naming strategy "%s" not found',
                        $namingStrategy,
                    ));
                }

                $config->setNamingStrategy(namingStrategy: Assert::isInstanceOf(
                    $container->get($namingStrategy),
                    \Doctrine\ORM\Mapping\NamingStrategy::class,
                ));
            } else {
                $config->setNamingStrategy(namingStrategy: $namingStrategy);
            }
        }

        $quoteStrategy = $options->getQuoteStrategy();
        if ($quoteStrategy) {
            // These alternatives are mutually exclusive; the following code consumes the selected state.
            // @mago-expect lint:no-else-clause(1)
            if (is_string(value: $quoteStrategy)) {
                if (!$container->has($quoteStrategy)) {
                    throw new InvalidArgumentException(message: sprintf(
                        'Quote strategy "%s" not found',
                        $quoteStrategy,
                    ));
                }

                $config->setQuoteStrategy(quoteStrategy: Assert::isInstanceOf(
                    $container->get($quoteStrategy),
                    \Doctrine\ORM\Mapping\QuoteStrategy::class,
                ));
            } else {
                $config->setQuoteStrategy(quoteStrategy: $quoteStrategy);
            }
        }

        $repositoryFactory = $options->getRepositoryFactory();
        if ($repositoryFactory) {
            // These alternatives are mutually exclusive; the following code consumes the selected state.
            // @mago-expect lint:no-else-clause(1)
            if (is_string(value: $repositoryFactory)) {
                if (!$container->has($repositoryFactory)) {
                    throw new InvalidArgumentException(message: sprintf(
                        'Repository factory "%s" not found',
                        $repositoryFactory,
                    ));
                }

                $config->setRepositoryFactory(repositoryFactory: Assert::isInstanceOf(
                    $container->get($repositoryFactory),
                    \Doctrine\ORM\Repository\RepositoryFactory::class,
                ));
            } else {
                $config->setRepositoryFactory(repositoryFactory: $repositoryFactory);
            }
        }

        $entityListenerResolver = $options->getEntityListenerResolver();
        if ($entityListenerResolver) {
            // These alternatives are mutually exclusive; the following code consumes the selected state.
            // @mago-expect lint:no-else-clause(1)
            if ($entityListenerResolver instanceof EntityListenerResolver) {
                $config->setEntityListenerResolver(resolver: $entityListenerResolver);
            } else {
                $config->setEntityListenerResolver(resolver: Assert::isInstanceOf(
                    $container->get($entityListenerResolver),
                    \Doctrine\ORM\Mapping\EntityListenerResolver::class,
                ));
            }
        }

        $secondLevelCache = $options->getSecondLevelCache();

        if ($secondLevelCache->isEnabled()) {
            $regionsConfig = new RegionsConfiguration(
                defaultLifetime: $secondLevelCache->getDefaultLifetime(),
                defaultLockLifetime: $secondLevelCache->getDefaultLockLifetime(),
            );

            /**
             * @mago-var mixed $regionName
             * @mago-var mixed $regionConfig
             */
            foreach ($secondLevelCache->getRegions() as $regionName => $regionConfig) {
                if (($regionConfig['lifetime'] ?? null) !== null) {
                    $regionsConfig->setLifetime(
                        name: Assert::string($regionName),
                        lifetime: Assert::integer($regionConfig['lifetime']),
                    );
                }

                if (($regionConfig['lock_lifetime'] ?? null) === null) {
                    continue;
                }

                $regionsConfig->setLockLifetime(
                    name: Assert::string($regionName),
                    lifetime: Assert::integer($regionConfig['lock_lifetime']),
                );
            }

            // As Second Level Cache caches queries results, we reuse the result cache impl
            $cacheFactory = new DefaultCacheFactory(regionsConfig: $regionsConfig, cacheItemPool: Assert::isInstanceOf(
                $config->getResultCache(),
                CacheItemPoolInterface::class,
            ));
            $cacheFactory->setFileLockRegionDirectory(
                fileLockRegionDirectory: $secondLevelCache->getFileLockRegionDirectory(),
            );

            $cacheConfiguration = new CacheConfiguration();
            $cacheConfiguration->setCacheFactory(factory: $cacheFactory);
            $cacheConfiguration->setRegionsConfiguration(regionsConfig: $regionsConfig);

            $config->setSecondLevelCacheEnabled();
            $config->setSecondLevelCacheConfiguration(cacheConfig: $cacheConfiguration);
        }

        $schemaAssetsFilter = $options->getSchemaAssetsFilter();
        if ($schemaAssetsFilter) {
            $config->setSchemaAssetsFilter(schemaAssetsFilter: $schemaAssetsFilter);
        }

        $className = $options->getDefaultRepositoryClassName();
        if ($className) {
            Assert::isAOf($className, EntityRepository::class);
            $config->setDefaultRepositoryClassName(className: $className);
        }

        $this->setupDBALConfiguration(container: $container, config: $config);

        return $config;
    }

    /** @return class-string<DoctrineORMModuleConfiguration> */
    protected function getOptionsClass(): string
    {
        return DoctrineORMModuleConfiguration::class;
    }
}
