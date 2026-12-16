<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\Parser;
use PhpParser\ParserFactory;

trait MailStatementPatterns
{
    private Parser $parser;

    private function usesVariables(Node|array $nodes, array $names): bool
    {
        return (new NodeFinder())->findFirst($nodes, static fn(Node $node): bool =>
            $node instanceof Variable && in_array($node->name, $names, true)) !== null;
    }

    private function consume(string $pattern, array &$stmts, array &$bindings, bool $fromEnd = false): bool
    {
        $this->parser ??= (new ParserFactory())->createForNewestSupportedVersion();
        $expected = $this->parser->parse('<?php ' . $pattern);
        $length = count($expected);
        $offset = $fromEnd ? -$length : 0;
        if (!$this->matchNode($expected, array_slice($stmts, $offset, $length), $bindings)) {
            return false;
        }
        array_splice($stmts, $offset, $length);
        return true;
    }

    // In patterns, $name captures a local variable and $_name captures an expression.
    // Match resolved class names and allow positional calls for named arguments.
    private function matches(string $pattern, array $stmts, array &$bindings): bool
    {
        $this->parser ??= (new ParserFactory())->createForNewestSupportedVersion();
        $captures = $bindings;
        if (!$this->matchNode($this->parser->parse('<?php ' . $pattern), $stmts, $captures)) {
            return false;
        }
        $bindings = $captures;
        return true;
    }

    private function matchNode(mixed $pattern, mixed $actual, array &$bindings): bool
    {
        if (is_array($pattern)) {
            if (!is_array($actual) || count($pattern) !== count($actual)) {
                return false;
            }
            foreach ($pattern as $key => $item) {
                if (!$this->matchNode($item, $actual[$key] ?? null, $bindings)) {
                    return false;
                }
            }
            return true;
        }
        if (!$pattern instanceof Node) {
            return $pattern === $actual;
        }
        if ($pattern instanceof Variable && $pattern->name !== 'this') {
            if (!$actual instanceof Expr || (!str_starts_with($pattern->name, '_')
                && (!$actual instanceof Variable || !is_string($actual->name)))
            ) {
                return false;
            }
            $bindings[$pattern->name] ??= $actual;
            return $this->nodeComparator->areNodesEqual($bindings[$pattern->name], $actual);
        }
        if ($pattern instanceof Name) {
            return $actual instanceof Name && $this->isName($actual, $pattern->toString());
        }
        if (!$actual instanceof Node || $pattern::class !== $actual::class) {
            return false;
        }
        foreach ($pattern->getSubNodeNames() as $key) {
            if ($pattern instanceof Arg && $actual instanceof Arg && $key === 'name' && $actual->name === null) {
                continue;
            }
            if (!$this->matchNode($pattern->$key, $actual->$key, $bindings)) {
                return false;
            }
        }
        return true;
    }

    /** @return Stmt[] */
    private function replace(string $template, array $bindings): array
    {
        $stmts = $this->parser->parse('<?php ' . $template);
        $this->traverseNodesWithCallable($stmts, static function (Node $node) use ($bindings): ?Expr {
            return $node instanceof Variable && isset($bindings[$node->name]) ? clone $bindings[$node->name] : null;
        });
        return $stmts;
    }
}
