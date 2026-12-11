<?php

declare(strict_types=1);

namespace Jield\Export\Json;

use Doctrine\ORM\EntityManager;
use Jield\Stdlib\Service;
use JsonException;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

abstract class AbstractEntityJson
{
    protected string $name = 'entity';
    protected string $provider = 'provider';

    protected string $entity = 'Admin\Entity\Entity';

    protected int $chunkSize = 100_000;

    protected EntityManager $entityManager;
    protected mixed $providerInstance;

    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function __construct(
        protected readonly ContainerInterface $container,
    ) {
        $this->entityManager = Service::get($this->container, EntityManager::class);
        $this->providerInstance = $this->container->get($this->provider);
    }

    /** @param array<string, mixed> $criteria Field names and values to match. */
    protected function findCount(array $criteria): int
    {
        return $this->entityManager->getRepository(Assert::classExists($this->entity))->count(criteria: $criteria);
    }

    /**
     * @param array<string, mixed> $criteria Field names and values to match.
     * @return list<object>
     * @throws \UnexpectedValueException
     */
    protected function findSliced(int $offset, array $criteria = []): array
    {
        return $this->entityManager->getRepository(Assert::classExists($this->entity))->findBy(
            criteria: $criteria,
            orderBy: [],
            limit: $this->chunkSize,
            offset: $offset,
        );
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @throws JsonException
     * @throws \ReflectionException
     * @throws \UnexpectedValueException
     */
    public function getJsonData(): string
    {
        $i = 0;

        $jsonData = [];

        while ($i < $this->findCount(criteria: [])) {
            $elements = $this->findSliced(offset: $i);

            /** @mago-var mixed $element */
            foreach ($elements as $element) {
                /** @var \Jield\ApiTools\Provider\ProviderInterface $provider */
                $provider = $this->providerInstance;
                $jsonData[] = $provider->generateArray($element);
            }

            //clear the entity manager to prevent piling up entities
            $this->entityManager->clear();

            $i += $this->chunkSize;
        }

        return json_encode(value: $jsonData, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Default empty array.
     *
     * @return array<array-key, string> Names of exports that must run before this export.
     */
    public function getDependencies(): array
    {
        return [];
    }
}
