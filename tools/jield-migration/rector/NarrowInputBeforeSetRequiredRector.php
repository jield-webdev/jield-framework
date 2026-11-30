<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use Laminas\InputFilter\InputFilterInterface;
use Laminas\InputFilter\InputInterface;
use Laminas\InputFilter\MutableInputInterface;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use Rector\CodingStyle\Node\NameImporter;
use Rector\Naming\Naming\UseImportsResolver;
use Rector\PostRector\Guard\AddUseStatementGuard;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Webmozart\Assert\Assert;

final class NarrowInputBeforeSetRequiredRector extends AbstractRector
{
    public function __construct(
        private readonly NameImporter $nameImporter,
        private readonly UseImportsResolver $useImportsResolver,
        private readonly AddUseStatementGuard $addUseStatementGuard,
    ) {
    }

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Narrow a Laminas input to MutableInputInterface before calling setRequired()', [
            new CodeSample(
                '$filter->get("email")->setRequired(false);',
                'Assert::isInstanceOf($filter->get("email"), MutableInputInterface::class)->setRequired(false);',
            ),
        ]);
    }

    /** @return list<class-string<Node>> */
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }

    /** @param MethodCall $node */
    public function refactor(Node $node): ?Node
    {
        if (
            !$node->name instanceof Identifier
            || strcasecmp($node->name->toString(), 'setRequired') !== 0
            || $node->isPartialFunctionApplication()
        ) {
            return null;
        }

        $input = $node->var;
        $type = $this->getType($input);
        $filterType = new ObjectType(InputFilterInterface::class);
        $inputOrFilter = TypeCombinator::union(new ObjectType(InputInterface::class), $filterType);

        if (
            !$inputOrFilter->isSuperTypeOf($type)->yes()
            || $filterType->isSuperTypeOf($type)->yes()
            || $type->hasMethod('setRequired')->yes()
        ) {
            return null;
        }

        $this->narrowParentFilters($input, $inputOrFilter, $filterType);
        $node->var = $this->assertInstanceOf($input, MutableInputInterface::class);

        return $node;
    }

    private function narrowParentFilters(Expr $expr, Type $inputOrFilter, ObjectType $filterType): void
    {
        if (!$expr instanceof MethodCall || !$expr->name instanceof Identifier || !$this->isName($expr->name, 'get')) {
            return;
        }

        $parent = $expr->var;
        $parentType = $this->getType($parent);
        if (
            $filterType->isSuperTypeOf($parentType)->yes()
            || !$inputOrFilter->isSuperTypeOf($parentType)->yes()
            || $parentType->hasMethod('get')->yes()
        ) {
            return;
        }

        $this->narrowParentFilters($parent, $inputOrFilter, $filterType);
        $expr->var = $this->assertInstanceOf($parent, InputFilterInterface::class);
    }

    /** @param class-string $class */
    private function assertInstanceOf(Expr $value, string $class): StaticCall
    {
        return new StaticCall($this->importedName(Assert::class), 'isInstanceOf', [
            new Arg($value),
            new Arg(new ClassConstFetch($this->importedName($class), 'class')),
        ]);
    }

    /** @param class-string $class */
    private function importedName(string $class): Name
    {
        $name = new FullyQualified($class);
        $file = $this->getFile();
        if (!$this->addUseStatementGuard->shouldTraverse($file->getNewStmts(), $file)) {
            return $name;
        }

        return $this->nameImporter->importName($name, $file, $this->useImportsResolver->resolve()) ?? $name;
    }
}
