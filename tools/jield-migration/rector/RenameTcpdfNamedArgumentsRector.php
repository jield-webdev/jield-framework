<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use TCPDF;

final class RenameTcpdfNamedArgumentsRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Rename legacy named arguments to match the installed TCPDF signatures', [
            new CodeSample(
                <<<'PHP'
                $pdf = new TCPDF(orientation: 'L');
                $pdf->Output(dest: 'S');
                PHP,
                <<<'PHP'
                $pdf = new TCPDF(_orientation: 'L');
                $pdf->Output(_dest: 'S');
                PHP,
            ),
        ]);
    }

    /** @return list<class-string<Node>> */
    public function getNodeTypes(): array
    {
        return [MethodCall::class, NullsafeMethodCall::class, StaticCall::class, New_::class];
    }

    /** @param MethodCall|NullsafeMethodCall|StaticCall|New_ $node */
    public function refactor(Node $node): ?Node
    {
        $methodName = $node instanceof New_
            ? '__construct'
            : ($node->name instanceof Identifier ? $node->name->toString() : null);
        if ($methodName === null || $node->isFirstClassCallable()) {
            return null;
        }

        $namedArgs = [];
        $positionalCount = 0;
        foreach ($node->getArgs() as $arg) {
            if ($arg->unpack) {
                return null;
            }
            if ($arg->name === null) {
                ++$positionalCount;
            } else {
                $namedArgs[] = $arg->name;
            }
        }
        if ($namedArgs === []) {
            return null;
        }

        $method = $this->resolveTcpdfMethod($node, $methodName);
        if ($method === null) {
            return null;
        }

        $positions = [];
        foreach ($method->getOnlyVariant()->getParameters() as $position => $parameter) {
            $positions[$parameter->getName()] = $position;
        }

        $usedNames = [];
        $changes = [];
        foreach ($namedArgs as $identifier) {
            $name = $identifier->toString();
            $prefixedName = '_' . $name;
            if (!isset($positions[$name]) && isset($positions[$prefixedName])) {
                $name = $prefixedName;
                $changes[] = [$identifier, $name];
            }
            if (isset($usedNames[$name]) || ($positions[$name] ?? $positionalCount) < $positionalCount) {
                return null;
            }
            $usedNames[$name] = true;
        }

        foreach ($changes as [$identifier, $name]) {
            $identifier->name = $name;
        }

        return $changes === [] ? null : $node;
    }

    private function resolveTcpdfMethod(
        MethodCall|NullsafeMethodCall|StaticCall|New_ $node,
        string $methodName,
    ): ?ExtendedMethodReflection {
        $scope = $node->getAttribute(AttributeKey::SCOPE);
        if (!$scope instanceof Scope) {
            return null;
        }

        $receiverType = match (true) {
            $node instanceof MethodCall || $node instanceof NullsafeMethodCall
                => TypeCombinator::removeNull($this->getType($node->var)),
            $node->class instanceof Name => $scope->resolveTypeByName($node->class),
            $node->class instanceof Class_ => $scope->getType($node),
            default => $scope->getType($node->class)->getObjectTypeOrClassStringObjectType(),
        };
        if (!(new ObjectType(TCPDF::class))->isSuperTypeOf($receiverType)->yes()) {
            return null;
        }

        $method = null;
        foreach ($receiverType->getObjectClassReflections() as $class) {
            if (!$class->hasNativeMethod($methodName)) {
                return null;
            }
            $method = $class->getNativeMethod($methodName);
            if ($method->getDeclaringClass()->getName() !== TCPDF::class) {
                return null;
            }
        }

        return $method;
    }
}
