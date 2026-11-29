<?php

declare(strict_types=1);

namespace JieldTest\Doctrine;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\Console\ConnectionProvider\SingleConnectionProvider;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\Proxy;
use DoctrineORMModule\Command\ReservedWordsCommand;
use Jield\ApiTools\Paginator\DoctrineORMAdapter;
use Jield\ApiTools\Provider\ProviderInterface;
use Jield\Search\Message\UpdateSearchEntitiesMessage;
use Jield\Search\Message\UpdateSearchEntityMessage;
use Jield\Search\Message\UpdateSearchIndexMessage;
use Jield\Search\Service\SearchServiceInterface;
use Jield\Search\Service\SearchUpdateService;
use JieldTest\Doctrine\TestAsset\PaginationEntity;
use JieldTest\Doctrine\TestAsset\SearchableEntity;
use Laminas\ServiceManager\ServiceManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class CompatibilityTest extends TestCase
{
    public function testPaginatorKeepsTotalCountAcrossWindows(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $configuration = ORMSetup::createAttributeMetadataConfiguration([__DIR__ . '/TestAsset'], true);
        $configuration->enableNativeLazyObjects(true);
        $manager = new EntityManager($connection, $configuration);
        new SchemaTool($manager)->createSchema([$manager->getClassMetadata(PaginationEntity::class)]);
        foreach (['Alpha', 'Bravo', 'Charlie'] as $name) {
            $manager->persist(new PaginationEntity($name));
        }
        $manager->flush();
        $adapter = new DoctrineORMAdapter(
            $manager->createQuery('SELECT e FROM ' . PaginationEntity::class . ' e ORDER BY e.name'),
        );
        $adapter->setProvider(new class implements ProviderInterface {
            public function generateArray($entity): array
            {
                return ['name' => $entity->name];
            }
        });
        self::assertSame(3, $adapter->count());
        self::assertSame([['name' => 'Bravo']], $adapter->getItems(1, 1));
        self::assertSame(3, $adapter->count());
        self::assertSame([['name' => 'Charlie']], $adapter->getItems(2, 2));
    }

    public function testSearchUpdatesResolveTheMappedEntityClass(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $configuration = ORMSetup::createAttributeMetadataConfiguration([__DIR__ . '/TestAsset'], true);
        $configuration->enableNativeLazyObjects(true);
        $manager = new EntityManager($connection, $configuration);
        $entityClass = SearchableEntity::class;
        $reference = $manager->getReference($entityClass, 7);

        $messages = [];
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static function (object $message) use (&$messages): Envelope {
            $messages[] = $message;
            return new Envelope($message);
        });
        $searchService = $this->createStub(SearchServiceInterface::class)::class;
        $service = new SearchUpdateService(new ServiceManager(), $bus, [
            ['entity' => $entityClass, 'service' => $searchService],
        ]);

        $service->updateEntity($reference, queued: true);
        $service->updateEntities(new ArrayCollection([$reference, new SearchableEntity(8)]));
        $service->updateIndex('Proxies\\' . Proxy::MARKER . '\\' . $entityClass);

        self::assertEquals([
            new UpdateSearchEntityMessage($entityClass, 7, [$searchService]),
            new UpdateSearchEntitiesMessage($entityClass, [7, 8], [$searchService]),
            new UpdateSearchIndexMessage($entityClass, [$searchService]),
        ], $messages);
    }

    public function testReservedWordCommandChecksTablesAndColumns(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE "select" ("from" INTEGER)');
        $tester = new CommandTester(new ReservedWordsCommand(new SingleConnectionProvider($connection)));
        self::assertSame(1, $tester->execute([]));
        self::assertStringContainsString('select', $tester->getDisplay());
        self::assertStringContainsString('from', $tester->getDisplay());
        $connection->executeStatement('DROP TABLE "select"');
        $connection->executeStatement('CREATE TABLE users (id INTEGER)');
        self::assertSame(0, $tester->execute([]));
    }
}
