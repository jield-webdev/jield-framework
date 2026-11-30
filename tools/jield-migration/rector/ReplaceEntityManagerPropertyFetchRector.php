<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use Doctrine\ORM\EntityRepository;
use PhpParser\Node;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\NodeNestingScope\ContextAnalyzer;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PHPStan\ScopeFetcher;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;

final class ReplaceEntityManagerPropertyFetchRector extends AbstractRector
{
    public function __construct(private readonly ContextAnalyzer $contextAnalyzer)
    {
    }

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Read the Doctrine repository entity manager through getEntityManager()', [
            new CodeSample('$this->_em->flush();', '$this->getEntityManager()->flush();'),
        ]);
    }

    /** @return \class-string */
    public function getNodeTypes(): array
    {
        return [AssignRef::class, PropertyFetch::class];
    }

    /** @param AssignRef|PropertyFetch $node */
    public function refactor(Node $node): ?MethodCall
    {
        if ($node instanceof AssignRef) {
            // Rector marks the source of a reference assignment. Its target must also stay writable.
            if ($node->var instanceof PropertyFetch) {
                $node->var->setAttribute(AttributeKey::IS_BEING_ASSIGNED, true);
            }

            return null;
        }

        if (
            !$node->var instanceof Variable
            || $node->var->name !== 'this'
            || !$node->name instanceof Identifier
            || $node->name->toString() !== '_em'
            || !$this->isObjectType($node->var, new ObjectType(EntityRepository::class))
        ) {
            return null;
        }

        $scope = ScopeFetcher::fetch($node);
        if (
            strcasecmp($scope->getFunctionName() ?? '', 'getEntityManager') === 0
            || $scope->isInExpressionAssign($node)
            || $this->contextAnalyzer->isLeftPartOfAssign($node)
            || $this->contextAnalyzer->isChangeableContext($node)
            || $node->getAttribute(AttributeKey::IS_ISSET_VAR)
            || $node->getAttribute(AttributeKey::IS_VARIABLE_LOOP)
        ) {
            return null;
        }

        $methodCall = new MethodCall($node->var, 'getEntityManager');
        $this->mirrorComments($methodCall, $node);

        return $methodCall;
    }
}
