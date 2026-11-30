<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use Laminas\InputFilter\BaseInputFilter;
use Laminas\InputFilter\Factory;
use Laminas\InputFilter\InputFilterFactory;
use Laminas\InputFilter\InputFilterInterface;
use Laminas\ServiceManager\AbstractFactory\ConfigAbstractFactory;
use Laminas\ServiceManager\AbstractFactory\ReflectionBasedAbstractFactory;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeFinder;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use Rector\CodingStyle\Node\NameImporter;
use Rector\Naming\Naming\UseImportsResolver;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Node\FileNode;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;

final class MigrateInputFilterFactoryConfigRector extends AbstractRector
{
    private const string LEGACY_FACTORY = 'Application\\Factory\\InputFilterFactory';

    public function __construct(
        private readonly NameImporter $nameImporter,
        private readonly UseImportsResolver $useImportsResolver,
        private readonly ReflectionProvider $reflectionProvider,
    ) {
    }

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace legacy input filter service registrations', [
            new CodeSample(
                'return [MyFilter::class => \\Application\\Factory\\InputFilterFactory::class];',
                'return [MyFilter::class => \\Laminas\\InputFilter\\InputFilterFactory::class];',
            ),
        ]);
    }

    public function getNodeTypes(): array
    {
        return [FileNode::class];
    }

    /** @param FileNode $node */
    public function refactor(Node $node): ?Node
    {
        if (!str_contains($this->getFile()->getFilePath(), '/config/')) {
            return null;
        }

        $changed = $this->updateConfiguredDependencies($node);
        $registrations = [];
        $usesLaminasFactory = false;
        foreach ((new NodeFinder())->findInstanceOf($node->stmts, Array_::class) as $array) {
            foreach ($array->items as $index => $item) {
                if ($this->classConstantName($item->value) !== self::LEGACY_FACTORY) {
                    continue;
                }
                $service = $this->classConstantName($item->key);
                if ($service === null || !$this->reflectionProvider->hasClass($service)) {
                    return $changed ? $node : null;
                }
                $class = $this->reflectionProvider->getClass($service);
                $factory = null;
                if ($class->implementsInterface(InputFilterInterface::class)) {
                    $factory = $this->needsAdditionalDependencies($class)
                        ? ReflectionBasedAbstractFactory::class
                        : InputFilterFactory::class;
                    $usesLaminasFactory = $usesLaminasFactory || $factory === InputFilterFactory::class;
                }
                $registrations[] = [$array, $index, $factory];
            }
        }
        if ($registrations === []) {
            return $changed ? $node : null;
        }

        $alias = $this->updateFactoryImport($node, $usesLaminasFactory);
        foreach ($registrations as [$array, $index, $factory]) {
            if ($factory === null) {
                // The legacy factory required the service to be an input filter.
                unset($array->items[$index]);
                continue;
            }
            $name = $factory === InputFilterFactory::class && $alias !== null
                ? new Name($alias, [AttributeKey::NAMESPACED_NAME => $factory])
                : $this->importName($factory);
            $array->items[$index]->value = new ClassConstFetch($name, 'class');
        }

        return $node;
    }

    private function updateFactoryImport(FileNode $node, bool $usesLaminasFactory): ?string
    {
        if (!$usesLaminasFactory) {
            $node->removeImports([self::LEGACY_FACTORY]);
            return null;
        }

        foreach ($node->getUsesAndGroupUses() as $use) {
            if (!$use instanceof Use_ || $use->type !== Use_::TYPE_NORMAL) {
                continue;
            }
            foreach ($use->uses as $import) {
                if ($import->name->toString() === self::LEGACY_FACTORY) {
                    $import->name = new Name(InputFilterFactory::class);
                    return $import->getAlias()->toString();
                }
            }
        }
        return null;
    }

    private function updateConfiguredDependencies(FileNode $node): bool
    {
        $changed = false;
        foreach ((new NodeFinder())->findInstanceOf($node->stmts, ArrayItem::class) as $configuration) {
            if (!$configuration->value instanceof Array_
                || $this->classConstantName($configuration->key) !== ConfigAbstractFactory::class
            ) {
                continue;
            }
            foreach ($configuration->value->items as $entry) {
                if (!$entry->value instanceof Array_) {
                    continue;
                }
                $service = $this->classConstantName($entry->key);
                if ($service === null || !str_contains($service, '\\InputFilter\\')
                    || !$this->reflectionProvider->hasClass($service)
                    || !$this->reflectionProvider->getClass($service)->isSubclassOf(BaseInputFilter::class)
                ) {
                    continue;
                }
                foreach ($entry->value->items as $dependency) {
                    if ($this->classConstantName($dependency->value) === Factory::class) {
                        continue 2;
                    }
                }
                array_unshift($entry->value->items, new ArrayItem(new ClassConstFetch($this->importName(Factory::class), 'class')));
                $entry->value->setAttribute(AttributeKey::NEWLINED_ARRAY_PRINT, true);
                $entry->value->setAttribute(AttributeKey::ORIGINAL_NODE, null);
                $changed = true;
            }
        }
        return $changed;
    }

    /** @param class-string $class */
    private function importName(string $class): Name
    {
        $name = new FullyQualified($class);
        return $this->nameImporter->importName($name, $this->getFile(), $this->useImportsResolver->resolve()) ?? $name;
    }

    private function classConstantName(?Node $node): ?string
    {
        if (!$node instanceof ClassConstFetch || !$node->class instanceof Name || !$this->isName($node->name, 'class')) {
            return null;
        }
        return $this->getName($node->class);
    }

    private function needsAdditionalDependencies(ClassReflection $class): bool
    {
        if (!$class->hasConstructor()) {
            return false;
        }

        $factoryType = new ObjectType(Factory::class);
        foreach ($class->getConstructor()->getVariants()[0]->getParameters() as $parameter) {
            if (!$parameter->isOptional() && !$factoryType->isSuperTypeOf($parameter->getType())->yes()) {
                return true;
            }
        }
        return false;
    }
}
