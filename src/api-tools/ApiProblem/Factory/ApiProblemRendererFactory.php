<?php

declare(strict_types=1);

namespace Jield\ApiTools\ApiProblem\Factory;

use Jield\ApiTools\ApiProblem\View\ApiProblemRenderer;
use Psr\Container\ContainerInterface;

use function boolval;

class ApiProblemRendererFactory
{
    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function __invoke(ContainerInterface $container): ApiProblemRenderer
    {
        /** @mago-var mixed $config */
        $config = $container->get('config');
        $displayExceptions = boolval($config['view_manager']['display_exceptions'] ?? false);

        $renderer = new ApiProblemRenderer();
        $renderer->setDisplayExceptions(flag: $displayExceptions);

        return $renderer;
    }
}
