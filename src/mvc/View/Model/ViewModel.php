<?php

declare(strict_types=1);

namespace Jield\Mvc\View\Model;

use ArrayIterator;
use Laminas\View\Exception\InvalidArgumentException;
use Laminas\View\Model\ClearableModelInterface;
use Laminas\View\Model\ModelInterface;
use Laminas\View\Model\RetrievableChildrenInterface;
use Traversable;
use Webmozart\Assert\Assert;

use function array_key_exists;
use function array_merge;
use function count;

/**
 * @psalm-no-seal-properties This object is a mixed property bag
 */
// Preserve the existing public API and the state and operations that implement it.
// @mago-expect lint:too-many-methods(1)
class ViewModel implements ModelInterface, ClearableModelInterface, RetrievableChildrenInterface
{
    /**
     * What variable a parent model should capture this model to
     *
     * @var non-empty-string
     */
    private string $captureTo = 'content';

    /**
     * Child models
     *
     * @var list<ModelInterface>
     */
    private array $children = [];

    /**
     * Is this a standalone, or terminal, model?
     */
    private bool $terminate = false;

    /**
     * View variables
     *
     * @var array<non-empty-string, mixed>
     */
    private array $variables;

    /**
     * Is this append to child with the same capture?
     */
    private bool $append = false;

    /**
     * @param iterable<mixed, mixed> $variables
     * @param array<non-empty-string, ModelInterface> $children
     */
    public function __construct(
        iterable $variables = [],
        private string $template = '',
        array $children = [],
    ) {
        $this->variables = self::collectVariables($variables);

        foreach ($children as $captureTo => $child) {
            $this->addChild($child, $captureTo);
        }
    }

    /**
     * Property overloading: set variable value
     *
     * @param non-empty-string $name
     */
    public function __set(string $name, mixed $value): void
    {
        $this->variables[$name] = $value;
    }

    /**
     * Property overloading: get variable value
     *
     * @param non-empty-string $name
     */
    public function __get(string $name): mixed
    {
        return $this->variables[$name] ?? null;
    }

    /**
     * Property overloading: do we have the requested variable value?
     *
     * @param non-empty-string $name
     */
    public function __isset(string $name): bool
    {
        return ($this->variables[$name] ?? null) !== null;
    }

    /**
     * Property overloading: unset the requested variable
     *
     * @param non-empty-string $name
     */
    public function __unset(string $name): void
    {
        unset($this->variables[$name]);
    }

    /** @inheritDoc */
    public function getVariable(string $name, mixed $default = null): mixed
    {
        return array_key_exists($name, $this->variables) ? $this->variables[$name] : $default;
    }

    /** @inheritDoc */
    public function setVariable(string $name, mixed $value): static
    {
        $this->__set($name, $value);

        return $this;
    }

    /** @param iterable<mixed, mixed> $variables */
    // Preserve the existing parameter contract used by callers and inherited interfaces.
    // @mago-expect lint:no-boolean-flag-parameter(1)
    public function setVariables(iterable $variables, bool $overwrite = false): static
    {
        if ($overwrite) {
            $this->variables = [];
        }

        $this->variables = array_merge($this->variables, self::collectVariables($variables));

        return $this;
    }

    /** @return array<non-empty-string, mixed> */
    private static function collectVariables(iterable $variables): array
    {
        $named = [];
        /**
         * @mago-var mixed $name
         * @mago-var mixed $value
         */
        foreach ($variables as $name => $value) {
            $named[Assert::stringNotEmpty($name)] = $value;
        }
        return $named;
    }

    /** @inheritDoc */
    public function getVariables(): array
    {
        return $this->variables;
    }

    public function clearVariables(): static
    {
        $this->variables = [];

        return $this;
    }

    public function setTemplate(string $template): static
    {
        $this->template = $template;
        return $this;
    }

    public function getTemplate(): string
    {
        return $this->template;
    }

    public function addChild(ModelInterface $child, ?string $captureTo = null, ?bool $append = null): static
    {
        if ($captureTo !== null) {
            $child = $child->setCaptureTo($captureTo);
        }

        if ($append !== null) {
            $child = $child->setAppend($append);
        }

        $this->children[] = $child;

        return $this;
    }

    public function getChildren(): array
    {
        return $this->children;
    }

    public function hasChildren(): bool
    {
        return $this->children !== [];
    }

    public function clearChildren(): static
    {
        $this->children = [];
        return $this;
    }

    // Preserve the existing parameter contract used by callers and inherited interfaces.
    // @mago-expect lint:no-boolean-flag-parameter(1)
    public function getChildrenByCaptureTo(string $capture, bool $recursive = true): array
    {
        $children = [];

        foreach ($this->children as $child) {
            if ($recursive === true && $child instanceof RetrievableChildrenInterface) {
                $children = array_merge($children, $child->getChildrenByCaptureTo($capture));
            }

            if ($child->captureTo() === $capture) {
                $children[] = $child;
            }
        }

        return $children;
    }

    /**
     * @param string $capture Capture target; an empty string is rejected.
     * @throws InvalidArgumentException If the capture target is empty.
     */
    public function setCaptureTo(string $capture): static
    {
        /** @psalm-suppress TypeDoesNotContainType Adding a defensive check here regardless of documented types */
        if ($capture === '') {
            throw new InvalidArgumentException('The `capture` target cannot be an empty string');
        }

        $this->captureTo = $capture;
        return $this;
    }

    public function captureTo(): string
    {
        return $this->captureTo;
    }

    public function setTerminal(bool $terminate): static
    {
        $this->terminate = $terminate;
        return $this;
    }

    public function terminate(): bool
    {
        return $this->terminate;
    }

    public function setAppend(bool $append): static
    {
        $this->append = $append;
        return $this;
    }

    public function isAppend(): bool
    {
        return $this->append;
    }

    public function count(): int
    {
        return count($this->children);
    }

    /**
     * Get iterator of children
     *
     * @return Traversable<int, ModelInterface>
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->children);
    }
}
