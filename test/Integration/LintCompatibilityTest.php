<?php

declare(strict_types=1);

namespace JieldTest\Integration;

use Doctrine\Persistence\ObjectManager;
use Doctrine\Persistence\ObjectRepository;
use DoctrineModule\Form\Element\Proxy;
use Jield\ApiTools\Enum\RouteMethodEnum;
use Jield\ApiTools\ValueObject\ListenerValueObject;
use Jield\Mvc\Navigation\View\Navigation\Menu;
use Laminas\Permissions\Acl\Role\GenericRole;
use Laminas\View\Exception\InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use stdClass;

final class LintCompatibilityTest extends TestCase
{
    public function testRoutePrivilegesPreserveOverridesAndMethodDefaults(): void
    {
        foreach ([RouteMethodEnum::GET, RouteMethodEnum::POST] as $method) {
            foreach ([null, '', '0', 'manage'] as $privilege) {
                $configuration = new ListenerValueObject(
                    listener: 'example',
                    route: '/example',
                    routeMethod: $method,
                    privilege: $privilege,
                )->toArray();

                $expected = $privilege === 'manage' ? 'manage' : ($method === RouteMethodEnum::GET ? 'view' : 'edit');
                self::assertSame(
                    $expected,
                    $configuration['router']['routes']['example']['options']['defaults']['privilege'],
                );
            }
        }
    }

    public function testNavigationAcceptsSupportedRoleRepresentations(): void
    {
        $menu = new Menu();
        foreach ([null, 'reader', new GenericRole('editor')] as $role) {
            self::assertSame($menu, $menu->setRole($role));
            self::assertSame($role, $menu->getRole());
        }
    }

    public function testDoctrineSelectorLoadsAndReusesItsObjects(): void
    {
        $entity = new stdClass();
        $repository = $this->createMock(ObjectRepository::class);
        $repository->expects(self::once())->method('findAll')->willReturn([$entity]);
        $manager = $this->createMock(ObjectManager::class);
        $manager->expects(self::once())->method('getRepository')->with(stdClass::class)->willReturn($repository);
        $proxy = new Proxy();
        $proxy->setObjectManager($manager);
        $proxy->setTargetClass(stdClass::class);

        self::assertSame([$entity], $proxy->getObjects());
        self::assertSame([$entity], $proxy->getObjects());
    }

    public function testNavigationRejectsUnrelatedRoleObjects(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Menu()->setRole(new stdClass());
    }
}
