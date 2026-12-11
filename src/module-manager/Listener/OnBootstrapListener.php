<?php

declare(strict_types=1);

namespace Jield\ModuleManager\Listener;

use Jield\ModuleManager\Feature\BootstrapListenerInterface;
use Jield\ModuleManager\ModuleEvent;
use Jield\ModuleManager\ModuleManager;
use Jield\Mvc\Application;
use Webmozart\Assert\Assert;

use function method_exists;

class OnBootstrapListener extends AbstractListener
{
    /**
     * @throws \ReflectionException
     */
    public function __invoke(ModuleEvent $e): void
    {
        $module = $e->getModule();
        if (
            !$module instanceof BootstrapListenerInterface
            && !method_exists(object_or_class: Assert::objectish($module), method: 'onBootstrap')
        ) {
            return;
        }

        /** @var ModuleManager $moduleManager */
        $moduleManager = $e->getTarget();
        $sharedEvents = Assert::notNull($moduleManager->getEventManager()->getSharedManager());
        $sharedEvents->attach(
            Application::class,
            ModuleManager::EVENT_BOOTSTRAP,
            Assert::isCallable([$module, 'onBootstrap']),
        );
    }
}
