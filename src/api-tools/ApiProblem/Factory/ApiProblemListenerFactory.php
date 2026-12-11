<?php

declare(strict_types=1);

namespace Jield\ApiTools\ApiProblem\Factory;

use Jield\ApiTools\ApiProblem\Listener\ApiProblemListener;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

class ApiProblemListenerFactory
{
    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function __invoke(ContainerInterface $container): ApiProblemListener
    {
        $filters = null;
        $config = [];

        if ($container->has('config')) {
            /** @mago-var mixed $config */
            $config = $container->get('config');
        }

        if (($config['api-tools-api-problem']['accept_filters'] ?? null) !== null) {
            /** @mago-var mixed $filters */
            $filters = $config['api-tools-api-problem']['accept_filters'];
        }

        Assert::true($filters === null || is_array($filters) || is_string($filters));
        return new ApiProblemListener(filters: $filters);
    }
}
