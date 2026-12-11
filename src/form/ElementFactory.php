<?php

declare(strict_types=1);

namespace Jield\Form;

use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

use function array_pop;
use function explode;
use function strtolower;

/**
 * Factory for instantiating form elements
 */
final class ElementFactory implements FactoryInterface
{
    /**
     * Create an instance of the requested class name.
     *
     * @throws \ReflectionException
     */
    public function __invoke(ContainerInterface $container, string $requestedName, ?array $options = null): object
    {
        $options ??= [];

        // These alternatives are mutually exclusive; the following code consumes the selected state.
        // @mago-expect lint:no-else-clause(1)
        if (($options['name'] ?? null) !== null) {
            /** @mago-var mixed $name */
            $name = $options['name'];
        } else {
            // 'Jield\Form\Element' -> 'element'
            $parts = explode(separator: '\\', string: $requestedName);
            $name = strtolower(string: array_pop(array: $parts));
        }

        if (($options['options'] ?? null) !== null) {
            /** @mago-var mixed $options */
            $options = $options['options'];
        }

        $elementClass = new \ReflectionClass(Assert::classExists($requestedName));
        return Assert::notNull($elementClass->newInstanceArgs(
            $elementClass->getConstructor() === null ? [] : [$name, $options],
        ));
    }
}
