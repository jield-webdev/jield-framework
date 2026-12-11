<?php

declare(strict_types=1);

namespace DoctrineModule\Service\Authentication;

use DoctrineModule\Authentication\Adapter\ObjectRepository;
use DoctrineModule\Options\Authentication;
use DoctrineModule\Service\AbstractFactory;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Webmozart\Assert\Assert;

use function is_string;
use function sprintf;

/**
 * Factory to create authentication adapter object.
 */
final class AdapterFactory extends AbstractFactory
{
    /**
     * {@inheritDoc}
     * @throws RuntimeException
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \ReflectionException
     */
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): ObjectRepository
    {
        $containerOptions = $this->getOptions(container: $container, key: 'authentication');

        if (!$containerOptions instanceof Authentication) {
            throw new RuntimeException(message: sprintf(
                'Invalid options received, expected %s, got %s.',
                Authentication::class,
                $containerOptions::class,
            ));
        }

        /** @mago-var mixed $objectManager */
        $objectManager = $containerOptions->getObjectManager();
        if (is_string(value: $objectManager)) {
            $containerOptions->setObjectManager(objectManager: Assert::isInstanceOf(
                $container->get($objectManager),
                \Doctrine\Persistence\ObjectManager::class,
            ));
        }

        return new ObjectRepository(options: $containerOptions);
    }

    public function getOptionsClass(): string
    {
        return Authentication::class;
    }
}
