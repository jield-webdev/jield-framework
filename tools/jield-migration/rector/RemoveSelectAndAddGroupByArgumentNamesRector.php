<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use Doctrine\ORM\QueryBuilder;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;

final class RemoveSelectAndAddGroupByArgumentNamesRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition(
            'Use positional arguments for Doctrine ORM QueryBuilder select(), addSelect(), where() and addGroupBy()',
            [
                new CodeSample(
                    <<<'PHP'
function buildQuery(\Doctrine\ORM\QueryBuilder $qb): void
{
    $qb->select(select: 'client')
        ->addSelect(select: 'client.name')
        ->where(predicates: 'client.active = true')
        ->addGroupBy(groupBy: 'client.id');
}
PHP,
                    <<<'PHP'
function buildQuery(\Doctrine\ORM\QueryBuilder $qb): void
{
    $qb->select('client')
        ->addSelect('client.name')
        ->where('client.active = true')
        ->addGroupBy('client.id');
}
PHP,
                ),
            ],
        );
    }

    /** @return array<class-string<Node>> */
    public function getNodeTypes(): array
    {
        return [MethodCall::class, NullsafeMethodCall::class];
    }

    /** @param MethodCall|NullsafeMethodCall $node */
    public function refactor(Node $node): ?Node
    {
        if (
            !$node->name instanceof Identifier
            || !$this->isNames($node->name, ['select', 'addSelect', 'where', 'addGroupBy'])
        ) {
            return null;
        }

        $namedArguments = [];
        $hasUnpackedArgument = false;
        foreach ($node->getRawArgs() as $argument) {
            if (!$argument instanceof Arg) {
                return null;
            }
            $hasUnpackedArgument = $hasUnpackedArgument || $argument->unpack;
            if ($argument->name !== null) {
                $namedArguments[] = $argument;
            }
        }

        if ($namedArguments === []) {
            return null;
        }

        $receiverType = TypeCombinator::removeNull($this->getType($node->var));
        if ($receiverType instanceof NeverType || !(new ObjectType(QueryBuilder::class))->isSuperTypeOf($receiverType)->yes()) {
            return null;
        }

        $methodName = $node->name->toString();
        foreach ($receiverType->getObjectClassReflections() as $classReflection) {
            if (
                $classReflection->isSubclassOf(QueryBuilder::class)
                && $classReflection->getNativeMethod($methodName)->getDeclaringClass()->getName() !== QueryBuilder::class
            ) {
                return null;
            }
        }

        foreach ($namedArguments as $argument) {
            $argument->name = null;
            // PHP requires arguments after an unpack to be named or unpacked.
            if ($hasUnpackedArgument) {
                $argument->value = new Array_([new ArrayItem($argument->value)]);
                $argument->unpack = true;
            }
        }

        return $node;
    }
}
