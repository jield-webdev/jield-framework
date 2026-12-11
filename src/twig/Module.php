<?php

declare(strict_types=1);

namespace Jield\Twig;

use InvalidArgumentException;
use Jield\ModuleManager\Feature\BootstrapListenerInterface;
use Jield\ModuleManager\Feature\ConfigProviderInterface;
use Jield\Mvc\MvcEvent;
use Jield\Stdlib\Service;
use Laminas\EventManager\EventInterface;
use Twig\Environment;
use Webmozart\Assert\Assert;

use function is_object;
use function is_string;

class Module implements BootstrapListenerInterface, ConfigProviderInterface
{
    /**
     * {@inheritDoc}
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \ReflectionException
     * @throws InvalidArgumentException
     */
    public function onBootstrap(EventInterface $e): void
    {
        $application = Assert::notNull(Assert::isInstanceOf($e, MvcEvent::class)->getApplication());
        $serviceManager = $application->getServiceManager();
        $environment = Service::get($serviceManager, Environment::class);

        $options = Service::get($serviceManager, ModuleOptions::class);

        // Setup extensions
        /** @mago-var mixed $extension */
        foreach ($options->getExtensions() as $extension) {
            // Allows modules to override/remove extensions.
            if (!($extension ?? null)) {
                continue;
            }

            // These alternatives are mutually exclusive; the following code consumes the selected state.
            // @mago-expect lint:no-else-clause(1)
            if (is_string($extension)) {
                /** @mago-var mixed $extension */
                $extension = $serviceManager->has($extension)
                    ? $serviceManager->get($extension)
                    : new \ReflectionClass(Assert::objectish($extension))->newInstance();
            } elseif (!is_object($extension)) {
                throw new InvalidArgumentException('Extensions should be a string or object.');
            }

            $environment->addExtension(Assert::isInstanceOf($extension, \Twig\Extension\ExtensionInterface::class));
        }
    }

    public function getConfig(): array
    {
        return new ConfigProvider()();
    }
}
