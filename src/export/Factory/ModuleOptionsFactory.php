<?php

declare(strict_types=1);

namespace Jield\Export\Factory;

use Jield\Export\Options\ModuleOptions;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

final class ModuleOptionsFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): ModuleOptions
    {
        /** @mago-var mixed $config */
        $config = $container->get('Config');

        /** @mago-var mixed $options */
        $options = $config['jield_export'] ?? [];
        if (!$options instanceof \Laminas\Stdlib\AbstractOptions) {
            $options = iterator_to_array(Assert::isIterable($options));
            $options = array_combine(array_map(Assert::string(...), array_keys($options)), $options);
        }
        return new ModuleOptions(options: $options);
    }
}
