<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use Laminas\Paginator\Paginator;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Cast\Int_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;

final class UpgradePaginatorRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Migrate instance-based Laminas Paginator calls to version 3', [
            new CodeSample(
                <<<'PHP'
                $paginator::setDefaultItemCountPerPage(count: 25);
                $paginator->setPageRange(pageRange: ceil($total / $paginator::getDefaultItemCountPerPage()));
                PHP,
                <<<'PHP'
                $paginator->setItemCountPerPage(itemCountPerPage: 25);
                $paginator->setPageRange(pageRange: (int) ceil($total / $paginator->getItemCountPerPage()));
                PHP,
            ),
        ]);
    }

    /** @return list<class-string<Node>> */
    public function getNodeTypes(): array
    {
        return [Expression::class, StaticCall::class, MethodCall::class, NullsafeMethodCall::class];
    }

    /** @param Expression|StaticCall|MethodCall|NullsafeMethodCall $node */
    public function refactor(Node $node): ?Node
    {
        if ($node instanceof Expression) {
            return $this->refactorDefaultSetter($node);
        }
        if ($node instanceof StaticCall) {
            if ($node->getRawArgs() !== [] || !$this->isPaginatorCall($node, 'getDefaultItemCountPerPage')) {
                return null;
            }

            $call = new MethodCall($node->class, 'getItemCountPerPage');
            $this->mirrorComments($call, $node);

            return $call;
        }

        if (
            !$node->name instanceof Identifier
            || !$this->isName($node->name, 'setPageRange')
            || !$this->isObjectType($node->var, new ObjectType(Paginator::class))
        ) {
            return null;
        }

        $arg = $this->singleArgument($node, 'pageRange');
        if (
            $arg === null
            || !$arg->value instanceof FuncCall
            || !$this->isName($arg->value, 'ceil')
            || $this->singleArgument($arg->value, 'num') === null
        ) {
            return null;
        }

        $arg->value = new Int_($arg->value);

        return $node;
    }

    private function refactorDefaultSetter(Expression $statement): ?Expression
    {
        $call = $statement->expr;
        if (!$call instanceof StaticCall || !$this->isPaginatorCall($call, 'setDefaultItemCountPerPage')) {
            return null;
        }

        $arg = $this->singleArgument($call, 'count');
        if ($arg === null) {
            return null;
        }
        if ($arg->name !== null) {
            $arg->name->name = 'itemCountPerPage';
        }

        $statement->expr = new MethodCall($call->class, 'setItemCountPerPage', [$arg]);
        $this->mirrorComments($statement->expr, $call);

        return $statement;
    }

    /** @phpstan-assert-if-true Expr $call->class */
    private function isPaginatorCall(StaticCall $call, string $method): bool
    {
        return $call->name instanceof Identifier
            && $this->isName($call->name, $method)
            && $call->class instanceof Expr
            && (new ObjectType(Paginator::class))->isSuperTypeOf($this->getType($call->class))->yes();
    }

    private function singleArgument(FuncCall|MethodCall|NullsafeMethodCall|StaticCall $call, string $name): ?Arg
    {
        $args = $call->getRawArgs();
        $arg = $args[0] ?? null;
        if (count($args) !== 1 || !$arg instanceof Arg || $arg->unpack) {
            return null;
        }

        return $arg->name === null || $arg->name->toString() === $name ? $arg : null;
    }
}
