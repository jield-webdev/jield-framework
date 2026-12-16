<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use Doctrine\ORM\Tools\Pagination\Paginator as ORMPaginator;
use DoctrineORMModule\Paginator\Adapter\DoctrinePaginator;
use DoctrineORMModule\Paginator\DoctrinePagination;
use Laminas\Paginator\Paginator;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Div;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\Cast\Int_;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\Int_ as Integer;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use Rector\CodingStyle\Node\NameImporter;
use Rector\Naming\Naming\UseImportsResolver;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Enum\NodeGroup;
use Rector\PostRector\Guard\AddUseStatementGuard;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;

final class UpgradePaginatorRector extends AbstractRector
{
    public function __construct(
        private readonly NameImporter $nameImporter,
        private readonly UseImportsResolver $useImportsResolver,
        private readonly AddUseStatementGuard $addUseStatementGuard,
    ) {
    }

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Upgrade Laminas paginator calls and simplify Doctrine pagination', [
            new CodeSample(
                <<<'PHP'
                $paginator = new Paginator(adapter: new PaginatorAdapter(paginator: new ORMPaginator(query: $query, fetchJoinCollection: false)));
                $paginator->setItemCountPerPage(itemCountPerPage: $page === 'all' ? PHP_INT_MAX : 30);
                $paginator->setCurrentPageNumber(pageNumber: $page);
                $paginator->setPageRange(pageRange: (int) ceil(num: $paginator->getTotalItemCount() / $paginator->getItemCountPerPage()));
                PHP,
                '$paginator = DoctrinePagination::paginate(query: $query, page: $page);',
            ),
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
        return [...NodeGroup::STMTS_AWARE, Expression::class, StaticCall::class, MethodCall::class, NullsafeMethodCall::class];
    }

    public function refactor(Node $node): ?Node
    {
        if (NodeGroup::isStmtAwareNode($node)) {
            return $this->refactorDoctrinePagination($node);
        }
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
            !($node instanceof MethodCall || $node instanceof NullsafeMethodCall)
            || !$node->name instanceof Identifier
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

    private function refactorDoctrinePagination(Node $node): ?Node
    {
        if (!isset($node->stmts) || count($node->stmts) < 4) {
            return null;
        }

        $stmts = array_values($node->stmts);
        foreach ($stmts as $index => $statement) {
            if (!$statement instanceof Expression || !$statement->expr instanceof Assign) {
                continue;
            }

            $assign = $statement->expr;
            $paginator = $assign->var;
            if (!$paginator instanceof Variable || !is_string($paginator->name) || !isset($stmts[$index + 3])) {
                continue;
            }
            $query = $this->doctrineQuery($assign->expr);
            if ($query === null) {
                continue;
            }

            $size = $this->setterValue($stmts[$index + 1], $paginator, 'setItemCountPerPage', 'itemCountPerPage');
            $page = $this->setterValue($stmts[$index + 2], $paginator, 'setCurrentPageNumber', 'pageNumber');
            $range = $this->setterValue($stmts[$index + 3], $paginator, 'setPageRange', 'pageRange');
            if ($page instanceof Int_) {
                $page = $page->expr;
            }
            if (
                !$page instanceof Variable || !is_string($page->name) || $page->name === $paginator->name
                || !$this->isStandardPageSize($size, $page)
                || !$this->isFullPageRange($range, $paginator)
            ) {
                continue;
            }

            $call = $this->nodeFactory->createStaticCall(DoctrinePagination::class, 'paginate', [
                'query' => $query,
                'page' => $page,
            ]);
            $assign->expr = $call;
            $duplicate = $this->isDuplicatePagination($stmts[$index + 4] ?? null, $paginator, $call);
            array_splice($stmts, $index + 1, $duplicate ? 4 : 3);
            $call->class = $this->paginationName();

            $scope = $statement->getAttribute(AttributeKey::SCOPE);
            if (
                $node instanceof ClassMethod && !$node->isStatic() && $page->name === 'page'
                && $scope instanceof Scope && $scope->hasVariableType('page')->no()
            ) {
                $previous = $stmts[$index - 1] ?? null;
                $beforeQuery = $previous instanceof Expression && $previous->expr instanceof Assign
                    && $this->nodeComparator->areNodesEqual($previous->expr->var, $query);
                $params = $this->nodeFactory->createMethodCall('this', 'params', ['page']);
                $readPage = new Expression(new Assign(new Variable('page'), $params));
                array_splice($stmts, $beforeQuery ? $index - 1 : $index, 0, [$readPage]);
            }

            $node->stmts = $stmts;
            return $node;
        }

        return null;
    }

    private function doctrineQuery(Expr $expr): ?Variable
    {
        foreach ([Paginator::class => 'adapter', DoctrinePaginator::class => 'paginator'] as $class => $argument) {
            if (!$expr instanceof New_ || !$expr->class instanceof Name || !$this->isName($expr->class, $class)) {
                return null;
            }
            $expr = $this->singleArgument($expr, $argument)?->value;
        }

        if (!$expr instanceof New_ || !$expr->class instanceof Name || !$this->isName($expr->class, ORMPaginator::class)) {
            return null;
        }
        $args = $expr->getRawArgs();
        if (count($args) !== 2 || !$args[0] instanceof Arg || !$args[1] instanceof Arg || $args[0]->unpack || $args[1]->unpack) {
            return null;
        }
        if ($args[0]->name?->toString() === 'fetchJoinCollection') {
            $args = array_reverse($args);
        }
        [$query, $fetchJoin] = $args;
        if (
            ($query->name !== null && $query->name->toString() !== 'query')
            || ($fetchJoin->name !== null && $fetchJoin->name->toString() !== 'fetchJoinCollection')
            || !$fetchJoin->value instanceof ConstFetch || !$this->isName($fetchJoin->value->name, 'false')
            || !$query->value instanceof Variable || !is_string($query->value->name)
        ) {
            return null;
        }

        return $query->value;
    }

    private function setterValue(Stmt $stmt, Variable $paginator, string $method, string $parameter): ?Expr
    {
        if (!$stmt instanceof Expression || !$stmt->expr instanceof MethodCall || $stmt->getComments() !== []) {
            return null;
        }
        $call = $stmt->expr;
        if (
            !$call->name instanceof Identifier || !$this->isName($call->name, $method)
            || !$this->nodeComparator->areNodesEqual($call->var, $paginator)
        ) {
            return null;
        }

        return $this->singleArgument($call, $parameter)?->value;
    }

    private function isStandardPageSize(?Expr $size, Variable $page): bool
    {
        return $size instanceof Ternary
            && $size->cond instanceof Identical
            && $this->nodeComparator->areNodesEqual($size->cond->left, $page)
            && $size->cond->right instanceof String_ && $size->cond->right->value === 'all'
            && $size->if instanceof ConstFetch && $this->isName($size->if->name, 'PHP_INT_MAX')
            // The legacy 30-item convention intentionally adopts DoctrinePagination's default of 25.
            && $size->else instanceof Integer && in_array($size->else->value, [25, 30], true);
    }

    private function isFullPageRange(?Expr $range, Variable $paginator): bool
    {
        if ($range instanceof Int_) {
            $range = $range->expr;
        }
        if (!$range instanceof FuncCall || !$this->isName($range, 'ceil')) {
            return false;
        }
        $division = $this->singleArgument($range, 'num')?->value;

        return $division instanceof Div
            && $this->nodeComparator->areNodesEqual($division->left, new MethodCall($paginator, 'getTotalItemCount'))
            && $this->nodeComparator->areNodesEqual($division->right, new MethodCall($paginator, 'getItemCountPerPage'));
    }

    private function isDuplicatePagination(?Stmt $next, Variable $paginator, StaticCall $call): bool
    {
        if (!$next instanceof Expression || !$next->expr instanceof Assign || $next->getComments() !== []
            || !$this->nodeComparator->areNodesEqual($next->expr->var, $paginator)
        ) {
            return false;
        }

        // Partially migrated controllers may already call the helper with its explicit default.
        $explicitDefault = clone $call;
        $explicitDefault->args[] = new Arg(new Integer(25), name: new Identifier('itemsPerPage'));

        return $this->nodeComparator->areNodesEqual($next->expr->expr, $call)
            || $this->nodeComparator->areNodesEqual($next->expr->expr, $explicitDefault);
    }

    private function paginationName(): Name
    {
        $name = new FullyQualified(DoctrinePagination::class);
        $file = $this->getFile();
        if (!$this->addUseStatementGuard->shouldTraverse($file->getNewStmts(), $file)) {
            return $name;
        }

        return $this->nameImporter->importName($name, $file, $this->useImportsResolver->resolve()) ?? $name;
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

    private function singleArgument(Expr\CallLike $call, string $name): ?Arg
    {
        $args = $call->getRawArgs();
        $arg = $args[0] ?? null;
        if (count($args) !== 1 || !$arg instanceof Arg || $arg->unpack) {
            return null;
        }

        return $arg->name === null || $arg->name->toString() === $name ? $arg : null;
    }
}
