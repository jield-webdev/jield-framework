<?php

declare(strict_types=1);

namespace Jield\ApiTools\OAuth2\Factory;

use Jield\ApiTools\OAuth2\Adapter\PdoAdapter;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Override;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

use function is_array;
use function sprintf;

final class PdoAdapterFactory implements FactoryInterface
{
    #[Override]
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): PdoAdapter
    {
        $config = Assert::isArrayAccessible($container->get('config'));

        /** @mago-var mixed $oauthConfig */
        $oauthConfig = $config['api-tools-oauth2'];

        $doctrine = Assert::isArrayAccessible($config['doctrine']);
        $connections = Assert::isArrayAccessible($doctrine['connection']);
        $connection = Assert::isArrayAccessible($connections['orm_default']);
        $params = Assert::isArrayAccessible($connection['params']);
        /** @mago-var mixed $username */
        $username = $params['user'] ?? null;
        /** @mago-var mixed $password */
        $password = $params['password'] ?? null;
        /** @mago-var mixed $options */
        $options = $params['driverOptions'] ?? [];

        $dsn = sprintf(
            'mysql:dbname=%s;host=%s',
            Assert::nullOrScalar($params['dbname']),
            Assert::nullOrScalar($params['host']),
        );

        $oauth2ServerConfig = [];
        if (($oauthConfig['storage_settings'] ?? null) !== null && is_array(value: $oauthConfig['storage_settings'])) {
            $oauth2ServerConfig = $oauthConfig['storage_settings'];
        }

        //Add 2 own options
        $oauth2ServerConfig['bcrypt_cost'] = 14;
        $oauth2ServerConfig['user_table'] = 'admin_user';

        return new PdoAdapter(connection: [
            'dsn' => $dsn,
            'username' => $username,
            'password' => $password,
            'options' => $options,
        ], config: $oauth2ServerConfig);
    }
}
