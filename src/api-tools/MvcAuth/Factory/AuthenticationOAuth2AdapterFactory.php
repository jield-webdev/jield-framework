<?php

declare(strict_types=1);

namespace Jield\ApiTools\MvcAuth\Factory;

use Jield\ApiTools\MvcAuth\Authentication\OAuth2Adapter;
use Laminas\ServiceManager\Exception\ServiceNotCreatedException;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

use function is_array;

final class AuthenticationOAuth2AdapterFactory
{
    /**
     * Intentionally empty and private to prevent instantiation
     */
    private function __construct()
    {
    }

    /**
     * Create and return an OAuth2Adapter instance.
     *
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public static function factory(array|string $type, array $config, ContainerInterface $container): OAuth2Adapter
    {
        if (($config['storage'] ?? null) === null || !is_array(value: $config['storage'])) {
            throw new ServiceNotCreatedException(message: 'Missing storage details for OAuth2 server');
        }

        return new OAuth2Adapter(
            oauth2Server: OAuth2ServerFactory::factory(config: $config['storage'], container: $container),
            types: is_array($type) ? array_map(Assert::string(...), $type) : Assert::string($type),
        );
    }
}
