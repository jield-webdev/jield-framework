<?php

declare(strict_types=1);

namespace Jield\Search\Factory;

use Doctrine\ORM\EntityManager;
use Jield\Stdlib\Service;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

final class UpdateSearchHandlerFactory implements FactoryInterface
{
    /**
     * @throws \ReflectionException
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): mixed
    {
        $class = new \ReflectionClass(Assert::objectish($requestedName));
        return $class->newInstanceArgs(
            $class->getConstructor() === null
                ? []
                : [
                    'container' => $container,
                    'entityManager' => Service::get($container, EntityManager::class),
                ],
        );
    }
}
