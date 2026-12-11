<?php

declare(strict_types=1);

namespace Jield\Authorize\Factory;

use Jield\Authorize\Config as AuthorizeConfig;
use Jield\Authorize\Provider\Role\Config;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

/**
 * Factory responsible of instantiating {@see \Jield\Authorize\Provider\Role\Config}
 */
class ConfigRoleProviderServiceFactory implements FactoryInterface
{
    /**
     * {@inheritDoc}
     *
     * @see \Laminas\ServiceManager\Factory\FactoryInterface::__invoke()
     */
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): Config
    {
        return new Config(config: \Webmozart\Assert\Assert::isArray(
            Assert::isArrayAccessible(
                Assert::isArrayAccessible($container->get(AuthorizeConfig::class))['role_providers'],
            )[Config::class],
        ));
    }
}
