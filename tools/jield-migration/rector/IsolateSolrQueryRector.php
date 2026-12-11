<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use Jield\Search\Service\AbstractSearchService;
use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use Rector\Contract\Rector\ConfigurableRectorInterface;
use Rector\PHPStan\ScopeFetcher;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\ConfiguredCodeSample;
use Rector\RuleDoc\RuleDefinition;

final class IsolateSolrQueryRector extends AbstractRector implements ConfigurableRectorInterface
{
    /** @var array<class-string, array{prepare?: list<string>, execute?: list<string>, extend?: array<string, string>}> */
    private array $services = [];

    public function configure(array $configuration): void
    {
        $this->services = $configuration;
    }

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Start a fresh Solarium query in configured search methods', [
            new ConfiguredCodeSample(
                <<<'PHP'
                    public function findActive(): ResultInterface
                    {
                        $this->query->setQuery('*:*');
                        return $this->getSolrClient()->select($this->query);
                    }
                    PHP,
                <<<'PHP'
                    public function findActive(): ResultInterface
                    {
                        $query = $this->getSolrClient()->createSelect();
                        $query->setQuery('*:*');
                        return $this->getSolrClient()->select($query);
                    }
                    PHP,
                ['ExampleSearchService' => ['execute' => ['findActive']]],
            ),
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
        $service = ScopeFetcher::fetch($node)->getClassReflection();
        if ($service === null || !$service->isSubclassOf(AbstractSearchService::class)) {
            return null;
        }
        $options = $this->services[$service->getName()] ?? [];
        $name = $node->name->toString();
        $prepare = in_array($name, $options['prepare'] ?? [], true);
        $execute = in_array($name, $options['execute'] ?? [], true);
        $delegate = $options['extend'][$name] ?? null;
        if (!$prepare && !$execute && $delegate === null) {
            return null;
        }

        $finder = new NodeFinder();
        if (
            $finder->findFirst($node, static fn(Node $child): bool => $child instanceof ArrowFunction
            || $child instanceof Closure
            || $child instanceof Function_
            || $child instanceof Variable
            && (
                $child->name === 'query'
                || !is_string($child->name)
            )) !== null
            || $finder->findFirst($node->stmts, fn(Node $child): bool => $this->isCurrentQuery($child)) === null
            || $finder->findFirst($node->stmts, fn(Node $child): bool => $child instanceof Assign
            && $this->isCurrentQuery($child->var)) !== null
        ) {
            return null;
        }

        $offset = 0;
        $query = new MethodCall(new MethodCall(new Variable('this'), 'getSolrClient'), 'createSelect');
        if ($delegate !== null) {
            $offset = $this->findDelegate($node, $delegate);
            if ($offset === null) {
                return null;
            }
            $query = new MethodCall(new Variable('this'), 'getQuery');
        }

        $assign = new Expression(new Assign(new Variable('query'), $query));
        $setup = [$assign];
        if ($prepare) {
            $setup[] = new Expression(new Assign($this->property('query'), new Variable('query')));
            $setup[] = new Expression(
                new Assign($this->property('facetSet'), new MethodCall(new Variable('query'), 'getFacetSet')),
            );
            $setup[] = new Expression(new Assign($this->property('facets'), new Array_()));
        }

        $this->traverseNodesWithCallable($node, fn(Node $child): ?Variable => $this->isCurrentQuery($child)
            ? new Variable('query')
            : null);
        array_splice($node->stmts, $offset, 0, $setup);

        return $node;
    }

    private function findDelegate(ClassMethod $method, string $delegate): ?int
    {
        $finder = new NodeFinder();
        foreach ($method->stmts ?? [] as $index => $statement) {
            if (
                $statement instanceof Expression
                && $statement->expr instanceof MethodCall
                && $this->isThisMethod($statement->expr, $delegate)
            ) {
                return $finder->findFirst($statement, fn(Node $child): bool => $this->isCurrentQuery($child)) === null
                    ? $index + 1
                    : null;
            }
            if ($finder->findFirst($statement, fn(Node $child): bool => $this->isCurrentQuery($child)) !== null) {
                return null;
            }
        }

        return null;
    }

    private function isCurrentQuery(Node $node): bool
    {
        return (
            $node instanceof PropertyFetch
            && $node->var instanceof Variable
            && $node->var->name === 'this'
            && $this->isName($node->name, 'query')
            || $node instanceof MethodCall
            && $this->isThisMethod($node, 'getQuery')
            && $node->getRawArgs() === []
        );
    }

    private function isThisMethod(MethodCall $call, string $method): bool
    {
        return $call->var instanceof Variable && $call->var->name === 'this' && $this->isName($call->name, $method);
    }

    private function property(string $name): PropertyFetch
    {
        return new PropertyFetch(new Variable('this'), $name);
    }
}
