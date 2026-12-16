<?php

declare(strict_types=1);

namespace JieldTest\Integration;

use ArrayObject;
use Jield\ApiTools\MvcAuth\Authorization\AclAuthorization;
use Jield\ApiTools\MvcAuth\Factory\AclAuthorizationFactory;
use Jield\Authorize\Provider\Identity\AuthenticationIdentityProvider;
use Jield\Authorize\Service\AccessRolesByUserInterface;
use Jield\Authorize\Service\HasPermitInterface;
use Jield\Bootstrap5\Form\View\Helper\FormMultiCheckbox as BootstrapCheckbox;
use Jield\Form\Element\MultiCheckbox;
use Jield\Form\View\Helper\FormMultiCheckbox;
use Jield\Stdlib\ArrayValue;
use Laminas\Authentication\AuthenticationService;
use Laminas\Authentication\Storage\NonPersistent;
use Laminas\Permissions\Acl\Role\GenericRole;
use Laminas\ServiceManager\ServiceManager;
use PHPUnit\Framework\TestCase;

final class MagoCompatibilityTest extends TestCase
{
    public function testAclAppliesMethodOverridesInBothDefaultModes(): void
    {
        foreach ([false, true, '0', '1'] as $denyByDefault) {
            $config = [
                'deny_by_default' => $denyByDefault,
                'Example-Controller' => ['entity' => ['GET' => false, 'POST' => true]],
            ];
            $container = new ServiceManager([
                'services' => ['config' => ['api-tools-mvc-auth' => ['authorization' => $config]]],
            ]);
            $acl = new AclAuthorizationFactory()($container, AclAuthorization::class);
            $resource = 'Example\\Controller::entity';

            self::assertSame(!$denyByDefault, $acl->isAllowed('guest', $resource, 'PATCH'));
            self::assertTrue($acl->isAllowed('guest', $resource, 'GET'));
            self::assertFalse($acl->isAllowed('guest', $resource, 'POST'));
        }
    }

    public function testGuestRoleKeepsItsConfiguredType(): void
    {
        foreach ([0, 7, 'guest', new GenericRole('visitor')] as $role) {
            $provider = new AuthenticationIdentityProvider(
                new AuthenticationService(new NonPersistent()),
                $this->createStub(AccessRolesByUserInterface::class),
                $this->createStub(HasPermitInterface::class),
                ['default_role' => $role, 'authenticated_role' => 42],
            );

            self::assertSame([$role], $provider->getIdentityRoles());
        }
    }

    public function testCheckboxOptionsRenderWithoutGlobalLabelAttributes(): void
    {
        $element = new MultiCheckbox('roles');
        $element->setValueOptions([
            ['value' => 'editor', 'label' => 'Editor', 'label_attributes' => ['title' => 'custom']],
            ['value' => 'reader', 'label' => 'Reader'],
        ]);
        $element->setValue('editor');

        foreach ([new FormMultiCheckbox(), new BootstrapCheckbox()] as $helper) {
            $html = $helper->render($element);
            self::assertSame(1, substr_count($html, 'title="custom"'));
            self::assertSame(1, substr_count($html, ' checked'));
            self::assertStringContainsString('value="editor" checked', $html);
        }
    }

    public function testArrayNormalizationPreservesKeysAndScalarValues(): void
    {
        self::assertSame([], ArrayValue::from(null));
        self::assertSame([false], ArrayValue::from(false));
        self::assertSame([0], ArrayValue::from(0));
        $data = ['key' => 'value', 5 => 42];
        foreach ([$data, (object) $data, new ArrayObject($data)] as $input) {
            self::assertSame($data, ArrayValue::from($input));
        }
    }
}
