<?php

declare(strict_types=1);

namespace Jield\Twig\Factory;

use Jield\Twig\ModuleOptions;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

class ModuleOptionsFactory implements FactoryInterface
{
    public function __invoke(
        ContainerInterface $container,
        string $requestedName,
        ?array $options = null,
    ): ModuleOptions {
        /** @mago-var mixed $config */
        $config = $container->get('config');

        /** @mago-var mixed $options */
        $options = $config['jield_twig'] ?? [];
        if (!$options instanceof \Laminas\Stdlib\AbstractOptions) {
            $options = iterator_to_array(Assert::isIterable($options));
            $options = array_combine(array_map(Assert::string(...), array_keys($options)), $options);
        }
        return new ModuleOptions($options);
    }
}
