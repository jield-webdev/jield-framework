<?php

declare(strict_types=1);

namespace Jield\Form;

use Laminas\InputFilter\Factory;
use Laminas\ServiceManager\ServiceManager;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

/** @psalm-import-type ServiceManagerConfiguration from \Laminas\ServiceManager\ServiceManager */
final class InputFilterFactory
{
    public static function create(?ContainerInterface $container = null): Factory
    {
        if ($container === null) {
            $dependencies = array_replace_recursive(
                new \Laminas\Filter\ConfigProvider()->getDependencyConfig(),
                new \Laminas\Validator\ConfigProvider()->getDependencyConfig(),
                new \Laminas\InputFilter\ConfigProvider()->getDependencyConfig(),
            );
            $services = Assert::isArrayAccessible($dependencies['services'] ?? []);
            $config = Assert::isArrayAccessible($services['config'] ?? []);
            $config['validators'] = new \DoctrineModule\ConfigProvider()->getValidatorConfig();
            $services['config'] = $config;
            $dependencies['services'] = $services;
            /** @var ServiceManagerConfiguration $managerConfiguration */
            $managerConfiguration = $dependencies;
            $container = new ServiceManager($managerConfiguration);
        }
        return Factory::new($container);
    }

    public static function normalizeSpecification(array $specification): array
    {
        /** @mago-var mixed $input */
        foreach ($specification as $name => &$input) {
            if (
                !(
                    is_string($name)
                    && is_array($input)
                    && !in_array($name, ['options', 'validators', 'filters'], true)
                )
            ) {
                continue;
            }

            $input['name'] ??= $name;
        }
        return $specification;
    }
}
