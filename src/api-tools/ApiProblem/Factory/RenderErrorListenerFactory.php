<?php

declare(strict_types=1);

namespace Jield\ApiTools\ApiProblem\Factory;

use Jield\ApiTools\ApiProblem\Listener\RenderErrorListener;
use Psr\Container\ContainerInterface;

use function boolval;

class RenderErrorListenerFactory
{
    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function __invoke(ContainerInterface $container): RenderErrorListener
    {
        /** @mago-var mixed $config */
        $config = $container->get('config');
        $displayExceptions = boolval($config['view_manager']['display_exceptions'] ?? false);

        $listener = new RenderErrorListener();
        $listener->setDisplayExceptions(flag: $displayExceptions);

        return $listener;
    }
}
