<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use Jield\Search\Service\AbstractSearchService;
use Jield\Search\Solr\QueryBuilder;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Cast\String_ as StringCast;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PhpParser\NodeVisitor;
use PHPStan\Type\TypeCombinator;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PHPStan\ScopeFetcher;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;

final class MigrateSolrQueryBuilderRector extends AbstractRector
{
    private const string LEGACY_BUILDER = 'Jield\Search\Solr\Expression\ExpressionBuilder';
    private const string LEGACY_COMPOSITE = 'Jield\Search\Solr\Expression\CompositeExpression';

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Convert supported Solr search statements to QueryBuilder', [
            new CodeSample(<<<'PHP'
                $eb = new \Jield\Search\Solr\Expression\ExpressionBuilder();
                $this->query->setQuery((string) $eb->all());
                $this->query->addFilterQuery(['key' => 'visible', 'query' => $eb->field('visible', true)]);
                PHP, <<<'PHP'
                $queryBuilder = new \Jield\Search\Solr\QueryBuilder($this->query);
                $expr = $queryBuilder->expr();
                $queryBuilder->search(null);
                $queryBuilder->addFilter('visible', $expr->eq('visible', true));
                PHP),
        ]);
    }

    /** @return list<class-string<Node>> */
    public function getNodeTypes(): array
    {
        return [ClassMethod::class];
    }

    /** @param ClassMethod $node */
    public function refactor(Node $node): ?Node
    {
        if ($node->stmts === null) {
            return null;
        }

        $finder = new NodeFinder();
        $newBuilder = $finder->findFirst($node->stmts, fn(Node $candidate): bool => $this->isLegacyBuilder($candidate));
        if ($newBuilder === null) {
            return null;
        }

        $scope = ScopeFetcher::fetch($node)->getClassReflection();
        if ($scope === null || !$scope->isSubclassOf(AbstractSearchService::class)) {
            return null;
        }

        $initializer = null;
        foreach ($node->stmts as $index => $statement) {
            if (
                $statement instanceof Expression
                && $statement->expr instanceof Assign
                && $statement->expr->expr === $newBuilder
                && $statement->expr->var instanceof Variable
                && is_string($statement->expr->var->name)
            ) {
                $initializer = $index;
                $legacy = $statement->expr->var->name;
                break;
            }
        }

        if (
            $initializer === null
            || $finder->findFirst($node, fn(Node $candidate): bool => (
                $candidate instanceof ArrowFunction
                || $candidate instanceof Closure
                || $candidate instanceof Function_
            )
            && $this->countUses($candidate, $legacy) > 0
            || $candidate instanceof MethodCall
            && $this->isNames($candidate->name, ['getDisMax', 'getEDisMax'])
            || $candidate instanceof Variable
            && (
                !is_string($candidate->name)
                || in_array($candidate->name, ['queryBuilder', 'expr'], true)
            )) !== null
        ) {
            return null;
        }

        $statements = $finder->findInstanceOf($node->stmts, Expression::class);
        $replacements = [];
        $uses = 1;
        $query = null;
        $expressionRequired = false;
        foreach ($statements as $statement) {
            $call = $statement->expr;
            if (!$call instanceof MethodCall) {
                continue;
            }

            $replacement = null;
            if ($this->isName($call->name, 'setQuery')) {
                $argument = $this->arguments($call, ['query'])['query'] ?? null;
                if (!$argument instanceof StringCast) {
                    continue;
                }

                $search = $argument->expr;
                if ($search instanceof Variable) {
                    $assignment = $this->findSearchAssignment($node, $statement, $search);
                    if ($assignment === null) {
                        continue;
                    }
                    $search = $assignment->expr->expr;
                }

                $replacement = $this->convertSearch($search, $legacy);
                if ($replacement !== null && isset($assignment)) {
                    $this->mirrorComments($replacement, $assignment);
                    $replacements[spl_object_id($assignment)] = NodeVisitor::REMOVE_NODE;
                    $uses += $this->countUses($assignment, $legacy);
                }
                unset($assignment);
            } elseif ($this->isName($call->name, 'addFilterQuery')) {
                $options = $this->arguments($call, ['filterQuery'])['filterQuery'] ?? null;
                $filter = $this->stringMap($options);
                if (
                    count($filter ?? []) !== 2
                    || !($filter['key'] ?? null) instanceof String_
                    || trim($filter['key']->value) === ''
                    || !isset($filter['query'])
                ) {
                    continue;
                }
                $expression = $this->convertFilter($filter['query'], $legacy);
                if ($expression !== null) {
                    $expressionRequired = true;
                    $replacement = $this->call('queryBuilder', 'addFilter', $filter['key'], $expression);
                }
            }

            if ($replacement === null) {
                continue;
            }
            if ($query !== null && !$this->nodeComparator->areNodesEqual($query, $call->var)) {
                return null;
            }
            $query = $call->var;
            $newStatement = new Expression($replacement);
            $this->mirrorComments($newStatement, $statement);
            $replacements[spl_object_id($statement)] = $newStatement;
            $uses += $this->countUses($statement, $legacy);
        }

        if ($query === null || $uses !== $this->countUses($node, $legacy)) {
            return null;
        }

        $assignments = $finder->find(
            $node->stmts,
            fn(Node $candidate): bool => $candidate instanceof Assign
            && $this->nodeComparator->areNodesEqual($candidate->var, $query),
        );
        $anchor = $node->stmts[$initializer];
        if ($query instanceof Variable && is_string($query->name)) {
            $queryInitializer = $node->stmts[$initializer + 1] ?? null;
            if (
                count($assignments) !== 1
                || !$queryInitializer instanceof Expression
                || !$queryInitializer->expr instanceof Assign
                || !$this->nodeComparator->areNodesEqual($queryInitializer->expr->var, $query)
                || !$queryInitializer->expr->expr instanceof MethodCall
                || !$this->isName($queryInitializer->expr->expr->name, 'createSelect')
                || !$this->isThisCall($queryInitializer->expr->expr->var, 'getSolrClient')
            ) {
                return null;
            }
            $replacements[spl_object_id($anchor)] = NodeVisitor::REMOVE_NODE;
            $anchor = $queryInitializer;
        } elseif (
            $assignments !== []
            || !(
                $query instanceof PropertyFetch
                && $query->var instanceof Variable
                && $query->var->name === 'this'
                && $this->isName($query->name, 'query')
            )
            && !$this->isThisCall($query, 'getQuery')
        ) {
            return null;
        }

        $initialize = new Expression(
            new Assign(new Variable('queryBuilder'), new New_(new FullyQualified(QueryBuilder::class), [new Arg(
                $query,
            )])),
        );
        $this->mirrorComments($initialize, $node->stmts[$initializer]);
        $setup = $anchor === $node->stmts[$initializer] ? [$initialize] : [$anchor, $initialize];
        if ($expressionRequired) {
            $setup[] = new Expression(new Assign(new Variable('expr'), $this->call('queryBuilder', 'expr')));
        }
        $replacements[spl_object_id($anchor)] = $setup;

        $this->traverseNodesWithCallable(
            $node,
            static fn(Node $child): Node|array|int|null => $replacements[spl_object_id($child)] ?? null,
        );

        return $node;
    }

    private function isLegacyBuilder(Node $node): bool
    {
        return (
            $node instanceof New_
            && $node->class instanceof Name
            && $this->isName($node->class, self::LEGACY_BUILDER)
            && $node->getRawArgs() === []
        );
    }

    private function isThisCall(Expr $expr, string $method): bool
    {
        return (
            $expr instanceof MethodCall
            && $expr->var instanceof Variable
            && $expr->var->name === 'this'
            && $this->isName($expr->name, $method)
            && $expr->getRawArgs() === []
        );
    }

    private function countUses(Node $node, string $variable): int
    {
        return count(new NodeFinder()->find(
            $node,
            static fn(Node $child): bool => $child instanceof Variable && $child->name === $variable,
        ));
    }

    /** @return Expression|null An assignment consumed once by the immediately following query setup. */
    private function findSearchAssignment(ClassMethod $method, Expression $use, Variable $variable): ?Expression
    {
        if (!is_string($variable->name) || $this->countUses($method, $variable->name) !== 2) {
            return null;
        }

        $index = array_search($use, $method->stmts ?? [], true);
        if (!is_int($index)) {
            return null;
        }

        $previous = $method->stmts[$index - 1] ?? null;
        if (
            $previous instanceof Expression
            && $previous->expr instanceof MethodCall
            && $this->isName($previous->expr->name, 'clearFilterQueries')
        ) {
            $previous = $method->stmts[$index - 2] ?? null;
        }

        return $previous instanceof Expression
        && $previous->expr instanceof Assign
        && $this->nodeComparator->areNodesEqual($variable, $previous->expr->var)
            ? $previous
            : null;
    }

    private function convertSearch(Expr $expr, string $legacy): ?MethodCall
    {
        if (!$this->isLegacyCall($expr, $legacy)) {
            return null;
        }

        if ($this->isName($expr->name, 'all') && $expr->getRawArgs() === []) {
            return $this->call('queryBuilder', 'search', new ConstFetch(new Name('null')));
        }
        if (!$this->isName($expr->name, 'advancedSearchQuery')) {
            return null;
        }

        $args = $this->arguments($expr, ['searchQuery', 'fields', 'boostFields']);
        if (!isset($args['searchQuery'])) {
            return null;
        }
        $fields = $args['fields'] ?? new Array_();
        $boosts = $this->stringMap($args['boostFields'] ?? new Array_());
        if (!$fields instanceof Array_ || $boosts === null) {
            return null;
        }

        foreach ($boosts as $boost) {
            if (
                !$boost instanceof Node\Scalar\Int_
                && !$boost instanceof Node\Scalar\Float_
                || $boost->value <= 0
                || !is_finite((float) $boost->value)
            ) {
                return null;
            }
        }

        $mapped = [];
        foreach ($fields->items as $item) {
            $value = $item->value;
            if (
                $item->key !== null
                || $item->unpack
                || $item->byRef
                || !$value instanceof String_
                || !$this->isField($value)
            ) {
                return null;
            }

            $boost = $boosts[$value->value] ?? (str_ends_with($value->value, '_sort') ? new Node\Scalar\Int_(2) : null);
            $mapped[$value->value] = $boost === null ? new Node\ArrayItem($value) : new Node\ArrayItem($boost, $value);
        }

        return new MethodCall(new Variable('queryBuilder'), 'search', [
            new Arg($args['searchQuery']),
            new Arg(new Array_(array_values($mapped), [AttributeKey::NEWLINED_ARRAY_PRINT => count($mapped) > 3])),
            new Arg(new Node\Scalar\Int_(0), name: new Identifier('minimumMatch')),
        ]);
    }

    private function convertFilter(Expr $expr, string $legacy): ?MethodCall
    {
        if (!$this->isLegacyCall($expr, $legacy)) {
            return null;
        }

        $args = $this->arguments($expr, ['expr', 'type']);
        if (
            $this->isName($expr->name, 'comp')
            && ($args['expr'] ?? null) instanceof Array_
            && ($args['type'] ?? null) instanceof ClassConstFetch
            && $args['type']->class instanceof Name
            && $this->isName($args['type']->class, self::LEGACY_COMPOSITE)
        ) {
            $operator = match ($this->getName($args['type']->name)) {
                'TYPE_AND' => 'andX',
                'TYPE_OR' => 'orX',
                default => null,
            };
            $children = [];
            foreach ($args['expr']->items as $item) {
                if (
                    $item->key !== null
                    || $item->unpack
                    || $item->byRef
                    || ($child = $this->convertFilter($item->value, $legacy)) === null
                ) {
                    return null;
                }
                $children[] = $child;
            }

            return $operator !== null && $children !== [] ? $this->call('expr', $operator, ...$children) : null;
        }

        if (!$this->isName($expr->name, 'field')) {
            return null;
        }
        $args = $this->arguments($expr, ['field', 'expr']);
        $field = $args['field'] ?? null;
        $value = $args['expr'] ?? null;
        if (!$field instanceof String_ || !$this->isField($field) || $value === null) {
            return null;
        }
        if ($this->isLegacyCall($value, $legacy)) {
            if ($this->isName($value->name, 'grp')) {
                $group = $this->arguments($value, ['expr']);
                if (isset($group['expr']) && $this->getType($group['expr'])->isArray()->yes()) {
                    return $this->call('expr', 'in', $field, $group['expr']);
                }
            }
            if ($this->isName($value->name, 'dateRange')) {
                $dates = $this->arguments($value, ['from', 'to']);
                if ($dates !== null && $dates !== []) {
                    return $this->call(
                        'expr',
                        'range',
                        $field,
                        $dates['from'] ?? new ConstFetch(new Name('null')),
                        $dates['to'] ?? new ConstFetch(new Name('null')),
                    );
                }
            }

            return null;
        }

        $type = $this->getType($value);
        return $type->isBoolean()->yes()
        || $type->isInteger()->yes()
        || $type->isFloat()->yes()
        || $value instanceof MethodCall
        && $this->isName($value->name, 'getId')
        && TypeCombinator::removeNull($type)->isInteger()->yes()
            ? $this->call('expr', 'eq', $field, $value)
            : null;
    }

    /** @phpstan-assert-if-true MethodCall $node */
    private function isLegacyCall(Expr $node, string $legacy): bool
    {
        return (
            $node instanceof MethodCall
            && $node->name instanceof Identifier
            && $node->var instanceof Variable
            && $node->var->name === $legacy
        );
    }

    private function isField(String_ $field): bool
    {
        return preg_match('/\A[A-Za-z_][A-Za-z0-9_.-]*\z/', $field->value) === 1;
    }

    /** @param list<string> $names
     * @return array<string, Expr>|null
     */
    private function arguments(CallLike $call, array $names): ?array
    {
        if ($call->isFirstClassCallable()) {
            return null;
        }
        $values = [];
        foreach ($call->getArgs() as $position => $arg) {
            $name = $arg->name?->toString() ?? $names[$position] ?? null;
            if (
                $name === null
                || !in_array($name, $names, true)
                || isset($values[$name])
                || $arg->unpack
                || $arg->byRef
            ) {
                return null;
            }
            $values[$name] = $arg->value;
        }

        return $values;
    }

    /** @return array<string, Expr>|null */
    private function stringMap(?Expr $expr): ?array
    {
        if (!$expr instanceof Array_) {
            return null;
        }
        $items = [];
        foreach ($expr->items as $item) {
            if (!$item->key instanceof String_ || $item->unpack || $item->byRef || isset($items[$item->key->value])) {
                return null;
            }
            $items[$item->key->value] = $item->value;
        }

        return $items;
    }

    private function call(string $receiver, string $method, Expr ...$values): MethodCall
    {
        return new MethodCall(
            new Variable($receiver),
            $method,
            array_map(static fn(Expr $expr): Arg => new Arg($expr), $values),
        );
    }
}
