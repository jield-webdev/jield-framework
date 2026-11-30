<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use Doctrine\Common\Collections\Criteria;
use Doctrine\Common\Collections\Order;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\OrderBy;
use Doctrine\ORM\Query\Expr\OrderBy as OrderByExpression;
use Doctrine\ORM\QueryBuilder;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\VariadicPlaceholder;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use SortDirection;

final class UseSortDirectionRector extends AbstractRector
{
    /** @var array<string, array<class-string, array{string, int, bool}>> */
    private const array ORDER_PARAMETERS = [
        'add' => [OrderByExpression::class => ['order', 1, false]],
        'addorderby' => [QueryBuilder::class => ['order', 1, false]],
        'orderby' => [
            QueryBuilder::class => ['order', 1, false],
            Criteria::class => ['orderings', 0, true],
        ],
        'findby' => [EntityRepository::class => ['orderBy', 1, true]],
        'findoneby' => [EntityRepository::class => ['orderBy', 1, true]],
    ];

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Use SortDirection enum cases in Doctrine ordering arguments', [
            new CodeSample(
                <<<'PHP'
function sortQuery(\Doctrine\ORM\QueryBuilder $builder): void
{
    $builder->orderBy('item.name', \Doctrine\Common\Collections\Order::Ascending->value);
}
PHP,
                <<<'PHP'
function sortQuery(\Doctrine\ORM\QueryBuilder $builder): void
{
    $builder->orderBy('item.name', \SortDirection::Ascending);
}
PHP,
            ),
        ]);
    }

    /** @return list<class-string<Node>> */
    public function getNodeTypes(): array
    {
        return [MethodCall::class, NullsafeMethodCall::class, New_::class, Attribute::class];
    }

    /** @param MethodCall|NullsafeMethodCall|New_|Attribute $node */
    public function refactor(Node $node): ?Node
    {
        $parameter = match (true) {
            $node instanceof Attribute => $this->isName($node->name, OrderBy::class) ? ['value', 0, true] : null,
            $node instanceof New_ => $this->findConstructorParameter($node),
            default => $this->findMethodParameter($node),
        };
        if ($parameter === null) {
            return null;
        }

        [$name, $position, $isOrderingMap] = $parameter;
        $arguments = $node instanceof Attribute ? $node->args : $node->getRawArgs();
        foreach ($arguments as $index => $argument) {
            if ($argument instanceof VariadicPlaceholder) {
                return null;
            }
            if (!$argument instanceof Arg || $argument->unpack) {
                continue;
            }
            if ($argument->name === null ? $index !== $position : $argument->name->toString() !== $name) {
                continue;
            }

            if ($isOrderingMap) {
                return $this->replaceOrderingMap($argument->value) ? $node : null;
            }

            $direction = $this->replaceDirection($argument->value);
            if ($direction === null) {
                return null;
            }

            $argument->value = $direction;
            return $node;
        }

        return null;
    }

    /** @return array{string, int, bool}|null */
    private function findConstructorParameter(New_ $node): ?array
    {
        if (!$node->class instanceof Name) {
            return null;
        }

        return match (true) {
            $this->isName($node->class, Criteria::class) => ['orderings', 1, true],
            $this->isName($node->class, OrderByExpression::class) => ['order', 1, false],
            default => null,
        };
    }

    /** @return array{string, int, bool}|null */
    private function findMethodParameter(MethodCall|NullsafeMethodCall $node): ?array
    {
        if (!$node->name instanceof Identifier) {
            return null;
        }

        $method = strtolower($node->name->toString());
        $parameters = self::ORDER_PARAMETERS[$method] ?? [];
        if ($parameters === []) {
            return null;
        }

        $receiverType = TypeCombinator::removeNull($this->getType($node->var));
        if ($receiverType instanceof NeverType) {
            return null;
        }

        foreach ($parameters as $class => $parameter) {
            if (!(new ObjectType($class))->isSuperTypeOf($receiverType)->yes()) {
                continue;
            }

            foreach ($receiverType->getObjectClassReflections() as $reflection) {
                if (
                    $reflection->isSubclassOf($class)
                    && $reflection->getNativeMethod($method)->getDeclaringClass()->getName() !== $class
                ) {
                    return null;
                }
            }

            return $parameter;
        }

        return null;
    }

    private function replaceOrderingMap(Expr $expression): bool
    {
        if (!$expression instanceof Array_) {
            return false;
        }

        $changed = false;
        foreach ($expression->items as $item) {
            if ($item->unpack || $item->byRef) {
                continue;
            }

            $direction = $this->replaceDirection($item->value);
            if ($direction !== null) {
                $item->value = $direction;
                $changed = true;
            }
        }

        return $changed;
    }

    private function replaceDirection(Expr $expression): ?ClassConstFetch
    {
        if (
            !$expression instanceof PropertyFetch
            || !$expression->name instanceof Identifier
            || $expression->name->toString() !== 'value'
        ) {
            return null;
        }

        $case = $expression->var;
        if (
            !$case instanceof ClassConstFetch
            || !$case->class instanceof Name
            || !$this->isName($case->class, Order::class)
            || !$case->name instanceof Identifier
            || !in_array($case->name->toString(), ['Ascending', 'Descending'], true)
        ) {
            return null;
        }

        $direction = new ClassConstFetch(new FullyQualified(SortDirection::class), $case->name);
        $this->mirrorComments($direction, $expression);

        return $direction;
    }
}
