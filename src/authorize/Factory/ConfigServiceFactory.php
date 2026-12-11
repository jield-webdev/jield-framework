<?php

declare(strict_types=1);

namespace Jield\Authorize\Factory;

use Doctrine\ORM\EntityManager;
use Jield\Authorize\Provider\Role\ObjectRepositoryProvider;
use Laminas\Permissions\Acl\Role\RoleInterface;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

class ConfigServiceFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): mixed
    {
        /** @mago-var mixed $config */
        $config = $container->get('config');

        $config = Assert::isArrayAccessible($config);
        $bjyAuthorizeConfig = Assert::isArrayAccessible($config['bjyauthorize'] ?? []);
        $jieldAuthorizeConfig = Assert::isArray($config['jield_authorize']);

        //Check if the role entity class implements the RoleInterface
        Assert::implementsInterface(value: $jieldAuthorizeConfig['role_entity_class'], interface: RoleInterface::class);

        //Inject the role_provider
        $bjyAuthorizeConfig['role_providers'] = [
            ObjectRepositoryProvider::class => [
                'object_manager' => EntityManager::class,
                'role_entity_class' => $jieldAuthorizeConfig['role_entity_class'],
            ],
        ];

        //Override the cache_enabled
        $bjyAuthorizeConfig['cache_enabled'] = $jieldAuthorizeConfig['cache_enabled'];

        //Override the default role
        $bjyAuthorizeConfig['default_role'] = $jieldAuthorizeConfig['default_role'];

        $bjyAuthorizeConfig['cache_key'] = 'jield-authorize-cache';

        //Override the authenticated role
        $bjyAuthorizeConfig['authenticated_role'] = $jieldAuthorizeConfig['authenticated_role'];

        $bjyAuthorizeConfig['login_route'] = $jieldAuthorizeConfig['login_route'] ?? 'user/login';

        return $bjyAuthorizeConfig;
    }
}
