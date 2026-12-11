<?php

declare(strict_types=1);

namespace DoctrineORMModule\Service;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\TypeProvider;
use Doctrine\DBAL\Types\TypeRegistry;
use DoctrineORMModule\Options\Configuration as DoctrineORMModuleConfiguration;
use InvalidArgumentException;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;
use RuntimeException;
use UnexpectedValueException;
use Webmozart\Assert\Assert;

use function sprintf;

/**
 * DBAL Configuration ServiceManager factory
 */
class DBALConfigurationFactory implements FactoryInterface
{
    public function __construct(
        protected string $name,
    ) {
    }

    /**
     * @throws RuntimeException
     * @throws \Doctrine\DBAL\Exception
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function __invoke(
        ContainerInterface $container,
        string $requestedName,
        ?array $options = null,
    ): Configuration {
        $config = new Configuration();
        $this->setupDBALConfiguration(container: $container, config: $config);

        return $config;
    }

    /**
     * @throws RuntimeException
     * @throws \Doctrine\DBAL\Exception
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws InvalidArgumentException
     */
    public function setupDBALConfiguration(ContainerInterface $container, Configuration $config): void
    {
        $options = $this->getOptions(container: $container);
        $config->setResultCache(Assert::isInstanceOf(
            $container->get($options->getResultCache()),
            \Psr\Cache\CacheItemPoolInterface::class,
        ));

        $middlewares = [];
        foreach ($options->getMiddlewares() as $middlewareName) {
            if (!$container->has($middlewareName)) {
                throw new InvalidArgumentException(message: 'Middleware not exists');
            }

            /** @mago-var mixed $middleware */
            $middleware = $container->get($middlewareName);
            if (!$middleware instanceof Middleware) {
                throw new UnexpectedValueException(message: sprintf(
                    'Invalid middleware with %s name. %s expected.',
                    $middlewareName,
                    Middleware::class,
                ));
            }

            $middlewares[] = $middleware;
        }

        $config->setMiddlewares(middlewares: $middlewares);

        $types = $options->getTypes();
        if ($types === []) {
            return;
        }

        // Configuration type providers are available starting with DBAL 4.6.
        $typeProvider = interface_exists(TypeProvider::class) ? $config->getTypeProvider() : null;
        /** @mago-var mixed $class */
        foreach ($types as $name => $class) {
            if (!$class instanceof Type) {
                Assert::string($class);
                Assert::isAOf($class, Type::class);
            }

            $name = Assert::string($name);
            if (!$typeProvider instanceof TypeRegistry) {
                $this->registerGlobalType($name, $class);
                continue;
            }

            if ($typeProvider->has($name)) {
                $typeProvider->override($name, $class);
                continue;
            }
            $typeProvider->register($name, $class);
        }
    }

    /** @param class-string<Type>|Type $type */
    private function registerGlobalType(string $name, string|Type $type): void
    {
        // DBAL 4.4 and 4.5 expose registration through the global type map.
        // @mago-expect analysis:deprecated-method
        if (Type::hasType($name)) {
            // @mago-expect analysis:deprecated-method
            Type::overrideType($name, $type);
            return;
        }
        // @mago-expect analysis:deprecated-method
        Type::addType($name, $type);
    }

    /**
     * @throws \RuntimeException
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function getOptions(ContainerInterface $container): DoctrineORMModuleConfiguration
    {
        /** @mago-var mixed $options */
        $options = $container->get('config');
        /** @mago-var mixed $options */
        $options = Assert::isArrayAccessible($options)['doctrine'];
        /** @mago-var mixed $options */
        $options = $options['configuration'][$this->name] ?? null;

        if ($options === null) {
            throw new RuntimeException(message: sprintf(
                'Configuration with name "%s" could not be found in "doctrine.configuration".',
                $this->name,
            ));
        }

        $optionsClass = $this->getOptionsClass();

        if (!$options instanceof \Laminas\Stdlib\AbstractOptions) {
            $options = iterator_to_array(Assert::isIterable($options));
            $options = array_combine(array_map(Assert::string(...), array_keys($options)), $options);
        }
        return new $optionsClass($options);
    }

    /** @return class-string<DoctrineORMModuleConfiguration> */
    protected function getOptionsClass(): string
    {
        return DoctrineORMModuleConfiguration::class;
    }
}
