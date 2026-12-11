<?php

declare(strict_types=1);

namespace Jield\ApiTools\ContentNegotiation\Factory;

use Jield\ApiTools\ContentNegotiation\ContentNegotiationOptions;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

use function is_array;

class ContentNegotiationOptionsFactory
{
    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function __invoke(ContainerInterface $container): ContentNegotiationOptions
    {
        $config = $this->getConfig(container: $container);
        return new ContentNegotiationOptions(options: array_combine(
            array_map(Assert::string(...), array_keys($config)),
            $config,
        ));
    }

    /**
     * Attempt to retrieve the api-tools-content-negotiation configuration.
     *
     * - Consults the container's 'config' service, returning an empty array
     *   if not found.
     * - Validates that the api-tools-content-negotiation key exists, and evaluates
     *   to an array; if not,returns an empty array.
     *
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    private function getConfig(ContainerInterface $container): array
    {
        if (!$container->has('config')) {
            return [];
        }

        /** @mago-var mixed $config */
        $config = $container->get('config');

        if (
            ($config['api-tools-content-negotiation'] ?? null) === null
            || !is_array(value: $config['api-tools-content-negotiation'])
        ) {
            return [];
        }

        return $config['api-tools-content-negotiation'];
    }
}
