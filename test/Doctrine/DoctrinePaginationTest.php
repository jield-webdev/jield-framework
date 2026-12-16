<?php

declare(strict_types=1);

namespace JieldTest\Doctrine;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use DoctrineORMModule\Paginator\DoctrinePagination;
use JieldTest\Doctrine\TestAsset\PaginationEntity;
use PHPUnit\Framework\TestCase;

use function array_keys;

final class DoctrinePaginationTest extends TestCase
{
    public function testPaginationPreservesPageMetadataAndResultKeys(): void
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

        $builder = $manager->createQueryBuilder()
            ->select('e')
            ->from(PaginationEntity::class, 'e', 'e.name')
            ->orderBy('e.name');

        $page = DoctrinePagination::paginate($builder, page: '2', itemsPerPage: 2);
        self::assertSame(2, $page->getCurrentPageNumber());
        self::assertSame(2, $page->getPageRange());
        self::assertSame(3, $page->getTotalItemCount());
        self::assertSame(['Charlie'], array_keys([...$page]));
        self::assertSame(['Alpha', 'Bravo'], array_keys([...$page->getItemsByPage(1)]));

        $query = $builder->getQuery()->setFirstResult(1)->setMaxResults(1);
        $last = DoctrinePagination::paginate($query, page: 99, itemsPerPage: 2);
        self::assertSame(2, $last->getCurrentPageNumber());
        self::assertSame(['Charlie'], array_keys([...$last]));
        self::assertSame(1, $query->getFirstResult());
        self::assertSame(1, $query->getMaxResults());

        $all = DoctrinePagination::paginate($builder, page: 'all', itemsPerPage: 2, fetchJoinCollection: true);
        self::assertSame(1, $all->getCurrentPageNumber());
        self::assertSame(1, $all->getPageRange());
        self::assertSame(['Alpha', 'Bravo', 'Charlie'], array_keys([...$all]));

        $builder->where('e.name = :name')->setParameter('name', 'Missing');
        $empty = DoctrinePagination::paginate($builder, page: PHP_INT_MAX);
        self::assertSame(1, $empty->getCurrentPageNumber());
        self::assertSame(0, $empty->getPageRange());
        self::assertSame(0, $empty->getTotalItemCount());
        self::assertSame([], [...$empty]);
    }
}
