<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use Doctrine\Persistence\ObjectManager;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;

final class RemoveFlushArgumentsRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove all arguments from Doctrine object manager flush() calls', [
            new CodeSample(
                '$this->entityManager->flush(entity: $entity);',
                '$this->entityManager->flush();',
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
            $node->args === []
            || !$node->name instanceof Identifier
            || !$this->isName($node->name, 'flush')
            || $node->isPartialFunctionApplication()
            || !$this->isObjectType($node->var, new ObjectType(ObjectManager::class))
        ) {
            return null;
        }

        $node->args = [];

        return $node;
    }
}
