<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use Laminas\ServiceManager\ServiceLocatorInterface;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;

final class RenameServiceLocatorGetArgumentRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Rename the named argument of Laminas service locator get() calls', [
            new CodeSample(
                '$serviceManager->get(name: CalendarLink::class);',
                '$serviceManager->get(id: CalendarLink::class);',
            ),
        ]);
    }

    /** @return list<class-string<Node>> */
    public function getNodeTypes(): array
    {
        return [MethodCall::class, NullsafeMethodCall::class];
    }

    /** @param MethodCall|NullsafeMethodCall $node */
    public function refactor(Node $node): ?Node
    {
        if (!$node->name instanceof Identifier || !$this->isName($node->name, 'get') || $node->isFirstClassCallable()) {
            return null;
        }

        $nameArgument = null;
        foreach ($node->getArgs() as $arg) {
            $argumentName = $arg->name?->toString();
            if ($argumentName === 'id') {
                return null;
            }
            if ($argumentName === 'name') {
                $nameArgument = $arg->name;
            }
        }

        $scope = $node->getAttribute(AttributeKey::SCOPE);
        if ($nameArgument === null || !$scope instanceof Scope) {
            return null;
        }

        $receiverType = TypeCombinator::removeNull($scope->getType($node->var));
        if (
            $receiverType instanceof NeverType
            || !(new ObjectType(ServiceLocatorInterface::class))->isSuperTypeOf($receiverType)->yes()
        ) {
            return null;
        }

        $nameArgument->name = 'id';

        return $node;
    }
}
