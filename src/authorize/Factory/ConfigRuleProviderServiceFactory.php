<?php

declare(strict_types=1);

namespace Jield\Authorize\Factory;

use Jield\Authorize\Config as AuthorizeConfig;
use Jield\Authorize\Provider\Rule\Config;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

/**
 * Factory responsible of instantiating {@see \Jield\Authorize\Provider\Rule\Config}
 */
class ConfigRuleProviderServiceFactory implements FactoryInterface
{
    /**
     * {@inheritDoc}
     *
     * @see \Laminas\ServiceManager\Factory\FactoryInterface::__invoke()
     */
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): Config
    {
        return new Config(rules: \Webmozart\Assert\Assert::isArray(
            Assert::isArrayAccessible(
                Assert::isArrayAccessible($container->get(AuthorizeConfig::class))['rule_providers'],
            )[Config::class],
        ));
    }
}
