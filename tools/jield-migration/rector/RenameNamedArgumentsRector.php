<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\TypeCombinator;
use Rector\Contract\Rector\ConfigurableRectorInterface;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;

final class RenameNamedArgumentsRector extends AbstractRector implements ConfigurableRectorInterface
{
    /** @var array<string, array<string, array<string, string>>> */
    private array $renamesByMethod = [];

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Rename named arguments on configured receiver types', [
            new CodeSample(
                "\$renderer->render(nameOrModel: 'news/list', values: \$data);",
                "\$renderer->render(templateNameOrModel: 'news/list', variables: \$data);",
            ),
        ]);
    }

    /** @param list<array{types: list<class-string>, methods: array<string, array<string, string>>}> $configuration */
    public function configure(array $configuration): void
    {
        $this->renamesByMethod = [];
        foreach ($configuration as ['types' => $types, 'methods' => $methods]) {
            foreach ($methods as $method => $renames) {
                $method = strtolower($method);
                foreach ($types as $type) {
                    $type                                  = strtolower($type);
                    $this->renamesByMethod[$method][$type] = array_replace(
                        $this->renamesByMethod[$method][$type] ?? [],
                        $renames,
                    );
                }
            }
        }
    }

    /** @return list<class-string<Node>> */
    public function getNodeTypes(): array
    {
        return [MethodCall::class, NullsafeMethodCall::class, StaticCall::class];
    }

    /** @param MethodCall|NullsafeMethodCall|StaticCall $node */
    public function refactor(Node $node): ?Node
    {
        if (!$node->name instanceof Identifier) {
            return null;
        }

        $types = $this->renamesByMethod[strtolower($node->name->toString())] ?? [];
        if ($types === []) {
            return null;
        }

        $receiver     = $node instanceof StaticCall ? $node->class : $node->var;
        $receiverType = TypeCombinator::removeNull($this->getType($receiver));
        $classNames   = $receiverType->getObjectClassNames();
        if (count($classNames) !== 1 || !$receiverType->isObject()->yes()) {
            return null;
        }

        $renames = $types[strtolower($classNames[0])] ?? [];
        if ($renames === []) {
            return null;
        }

        $usedNames = [];
        $changes   = [];
        foreach ($node->getRawArgs() as $arg) {
            if (!$arg instanceof Arg || $arg->unpack) {
                return null;
            }
            if ($arg->name === null) {
                continue;
            }

            $oldName = $arg->name->toString();
            $newName = $renames[$oldName] ?? $oldName;
            if (isset($usedNames[$newName])) {
                return null;
            }
            $usedNames[$newName] = true;
            if ($newName !== $oldName) {
                $changes[] = [$arg->name, $newName];
            }
        }

        foreach ($changes as [$identifier, $name]) {
            $identifier->name = $name;
        }

        return $changes === [] ? null : $node;
    }
}
