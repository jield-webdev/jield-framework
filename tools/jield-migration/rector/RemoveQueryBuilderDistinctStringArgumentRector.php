<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use Doctrine\DBAL\Query\QueryBuilder as DbalQueryBuilder;
use Doctrine\ORM\QueryBuilder as OrmQueryBuilder;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;

final class RemoveQueryBuilderDistinctStringArgumentRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove a string literal argument from Doctrine QueryBuilder distinct() calls', [
            new CodeSample(
                <<<'PHP'
function enableDistinct(\Doctrine\ORM\QueryBuilder $qb): void
{
    $qb->distinct('project.id');
}
PHP,
                <<<'PHP'
function enableDistinct(\Doctrine\ORM\QueryBuilder $qb): void
{
    $qb->distinct();
}
PHP,
            ),
        ]);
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
            || !$this->isName($node->name, 'distinct')
            || count($node->args) !== 1
        ) {
            return null;
        }

        $argument = $node->args[0];
        if (!$argument instanceof Arg || $argument->unpack || $argument->byRef || !$argument->value instanceof String_) {
            return null;
        }

        $receiverType = $this->getType($node->var);
        if ($node instanceof NullsafeMethodCall) {
            $receiverType = TypeCombinator::removeNull($receiverType);
        }

        $queryBuilderType = new UnionType([new ObjectType(OrmQueryBuilder::class), new ObjectType(DbalQueryBuilder::class)]);
        if ($receiverType instanceof NeverType || !$queryBuilderType->isSuperTypeOf($receiverType)->yes()) {
            return null;
        }

        $node->args = [];

        return $node;
    }
}
