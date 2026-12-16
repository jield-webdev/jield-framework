<?php

declare(strict_types=1);

namespace Jield\Search\Service;

use Doctrine\Common\Collections\Collection;
use Doctrine\Persistence\Proxy;
use InvalidArgumentException;
use Jield\Search\Entity\HasSearchInterface;
use Jield\Search\Message\UpdateSearchEntitiesMessage;
use Jield\Search\Message\UpdateSearchEntityMessage;
use Jield\Search\Message\UpdateSearchIndexMessage;
use Psr\Container\ContainerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Webmozart\Assert\Assert;

class SearchUpdateService
{
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly MessageBusInterface $bus,
        private readonly array $cores,
    ) {
    }

    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \Symfony\Component\Messenger\Exception\ExceptionInterface
     * @throws \RuntimeException
     */
    // Preserve the existing parameter contract used by callers and inherited interfaces.
    // @mago-expect lint:no-boolean-flag-parameter(1)
    public function updateEntity(HasSearchInterface $entity, bool $queued = false): void
    {
        $entityClassName = self::entityClassName($entity::class);
        if ($queued) {
            $this->bus->dispatch(new UpdateSearchEntityMessage(
                entityClassName: $entityClassName,
                entityId: Assert::integer($entity->getId()),
                searchServices: $this->findSearchServicesFromEntity($entityClassName),
            ));

            return;
        }

        $searchServiceNames = $this->findSearchServicesFromEntity($entityClassName);

        /** @mago-var mixed $searchServiceName */
        foreach ($searchServiceNames as $searchServiceName) {
            /** @var AbstractSearchService $searchServiceInstance */
            $searchServiceInstance = $this->container->get(Assert::string($searchServiceName));
            $searchServiceInstance->updateEntity(entity: $entity);
        }
    }

    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \Solarium\Exception\OutOfBoundsException
     */
    public function deleteDocument(HasSearchInterface $entity): void
    {
        $searchServiceNames = $this->findSearchServicesFromEntity(self::entityClassName($entity::class));

        /** @mago-var mixed $searchServiceName */
        foreach ($searchServiceNames as $searchServiceName) {
            /** @var AbstractSearchService $searchServiceInstance */
            $searchServiceInstance = $this->container->get(Assert::string($searchServiceName));
            $searchServiceInstance->deleteDocument(entity: $entity);
        }
    }

    /**
     * @throws \Symfony\Component\Messenger\Exception\ExceptionInterface
     * @throws \ReflectionException
     * @throws InvalidArgumentException
     */
    public function updateEntities(array|Collection $entities): void
    {
        //Always convert to array
        if ($entities instanceof Collection) {
            $entities = $entities->toArray();
        }

        //The array cannot be empty
        if ($entities === []) {
            return;
        }

        $firstEntity = Assert::object(reset($entities));
        $entityClassName = self::entityClassName($firstEntity::class);

        //We only push the ID's and the classname and the service into the job
        $entityIds = [];
        /** @mago-var mixed $updateAbleEntity */
        foreach ($entities as $updateAbleEntity) {
            $updateAbleEntity = Assert::isInstanceOf($updateAbleEntity, HasSearchInterface::class);
            $actualClassName = self::entityClassName($updateAbleEntity::class);
            if ($actualClassName !== $entityClassName) {
                throw new InvalidArgumentException(
                    message: 'All entities must be of the same class, got '
                    . $actualClassName
                    . ' and expected '
                    . $entityClassName,
                );
            }

            $entityIds[] = $updateAbleEntity->getId();
        }

        $this->bus->dispatch(new UpdateSearchEntitiesMessage(
            entityClassName: $entityClassName,
            entityIds: $entityIds,
            searchServices: $this->findSearchServicesFromEntity($entityClassName),
        ));
    }

    /**
     * @throws \Symfony\Component\Messenger\Exception\ExceptionInterface
     * @throws \ReflectionException
     */
    public function updateIndex(string $entityClassName): void
    {
        $entityClassName = Assert::classExists(self::entityClassName($entityClassName));

        //Only entity classnames which implement interface can be used
        Assert::isInstanceOf(
            value: new \ReflectionClass(Assert::objectish($entityClassName))->newInstance(),
            class: HasSearchInterface::class,
        );

        $this->bus->dispatch(new UpdateSearchIndexMessage(
            entityClassName: $entityClassName,
            searchServices: $this->findSearchServicesFromEntity($entityClassName),
        ));
    }

    private static function entityClassName(string $className): string
    {
        // Generated Doctrine proxy names encode the entity class after the marker.
        $marker = '\\' . Proxy::MARKER . '\\';
        $position = strrpos($className, $marker);
        return $position === false ? $className : substr($className, $position + strlen($marker));
    }

    private function findSearchServicesFromEntity(string $entity): array
    {
        Assert::implementsInterface(value: $entity, interface: HasSearchInterface::class);

        $services = [];

        /** @mago-var mixed $core */
        foreach ($this->cores as $core) {
            $core = Assert::isArray($core);
            if ($core['entity'] !== $entity) {
                continue;
            }

            $services[] = $core['service'];
        }

        return array_unique(array: $services);
    }
}
