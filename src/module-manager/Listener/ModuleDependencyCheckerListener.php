<?php

declare(strict_types=1);

namespace Jield\ModuleManager\Listener;

use Jield\ModuleManager\Exception;
use Jield\ModuleManager\Feature\DependencyIndicatorInterface;
use Jield\ModuleManager\ModuleEvent;
use Webmozart\Assert\Assert;

use function method_exists;
use function sprintf;

class ModuleDependencyCheckerListener
{
    /** @var array of already loaded modules, indexed by module name */
    protected array $loaded = [];

    /**
     * @throws Exception\MissingDependencyModuleException
     * @throws \ReflectionException
     */
    public function __invoke(ModuleEvent $e): void
    {
        $module = Assert::object($e->getModule());

        if (
            $module instanceof DependencyIndicatorInterface
            || method_exists($module, 'getModuleDependencies')
        ) {
            /** @mago-var mixed $dependencies */
            $dependencies = $module->getModuleDependencies();

            /** @mago-var mixed $dependencyModule */
            foreach (Assert::isIterable($dependencies) as $dependencyModule) {
                if (($this->loaded[$dependencyModule] ?? null) === null) {
                    throw new Exception\MissingDependencyModuleException(message: sprintf(
                        'Module "%s" depends on module "%s", which was not initialized before it',
                        $e->getModuleName(),
                        $dependencyModule instanceof \Stringable
                            ? $dependencyModule
                            : Assert::nullOrScalar($dependencyModule),
                    ));
                }
            }
        }

        $this->loaded[$e->getModuleName()] = true;
    }
}
