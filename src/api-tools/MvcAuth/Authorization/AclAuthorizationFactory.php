<?php

declare(strict_types=1);

namespace Jield\ApiTools\MvcAuth\Authorization;

use Webmozart\Assert\Assert;

use function boolval;
use function is_array;

// phpcs:ignore WebimpressCodingStandard.NamingConventions.AbstractClass.Prefix
abstract class AclAuthorizationFactory
{
    /**
     * Create and return an AclAuthorization instance populated with provided privileges.
     *
     * @throws \ReflectionException
     */
    public static function factory(array $config): AclAuthorization
    {
        $denyByDefault = boolval($config['deny_by_default'] ?? false);
        unset($config['deny_by_default']);

        // By default, create an open ACL
        $acl = new AclAuthorization();
        $acl->addRole('guest');
        $acl->allow();

        if ($denyByDefault) {
            $acl->deny('guest', null, null);
        }

        $grant = $denyByDefault ? $acl->allow(...) : $acl->deny(...);
        /** @mago-var mixed $set */
        foreach ($config as $set) {
            if (!is_array(value: $set) || ($set['resource'] ?? null) === null) {
                continue;
            }

            self::injectGrant(acl: $acl, grant: $grant, ruleSet: $set);
        }

        return $acl;
    }

    /**
     * Inject the ACL with the grant specified by a single rule set.
     *
     * @throws \ReflectionException
     */
    private static function injectGrant(AclAuthorization $acl, callable $grant, array $ruleSet): void
    {
        // Add new resource to ACL
        /** @mago-var mixed $resource */
        $resource = $ruleSet['resource'];
        Assert::true(is_string($resource) || $resource instanceof \Laminas\Permissions\Acl\Resource\ResourceInterface);
        $acl->addResource($resource);

        /** @mago-var mixed $privileges */
        $privileges = $ruleSet['privileges'] ?? null;

        // null privileges means no permissions were setup; nothing to do
        if (null === $privileges) {
            return;
        }

        Assert::true(is_string($privileges) || is_array($privileges));
        $grant('guest', $resource, $privileges);
    }
}
