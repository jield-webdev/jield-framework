<?php

declare(strict_types=1);

namespace Jield\ModuleManager\Listener;

use Jield\ModuleManager\Feature\AutoloaderProviderInterface;
use Jield\ModuleManager\Loader\AutoloaderFactory;
use Jield\ModuleManager\ModuleEvent;
use Webmozart\Assert\Assert;

use function method_exists;

class AutoloaderListener extends AbstractListener
{
    /**
     * @throws \ReflectionException
     */
    public function __invoke(ModuleEvent $e): void
    {
        $module = Assert::object($e->getModule());
        if (
            !$module instanceof AutoloaderProviderInterface
            && !method_exists($module, 'getAutoloaderConfig')
        ) {
            return;
        }
        /** @mago-var mixed $autoloaderConfig */
        $autoloaderConfig = $module->getAutoloaderConfig();
        AutoloaderFactory::factory($autoloaderConfig);
    }
}
