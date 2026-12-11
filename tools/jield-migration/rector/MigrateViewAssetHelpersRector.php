<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use Jield\Mvc\View\Renderer\PhpRenderer as JieldPhpRenderer;
use Jield\Twig\View\TwigRenderer;
use Laminas\View\Helper\AbstractJavascriptHelper;
use Laminas\View\Helper\HeadLink;
use Laminas\View\Helper\HeadScript;
use Laminas\View\Helper\InlineScript;
use Laminas\View\Helper\Placeholder\Position;
use Laminas\View\Renderer\PhpRenderer;
use Laminas\View\Renderer\Template;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\Cast\Array_ as ArrayCast;
use PhpParser\Node\Expr\Cast\String_ as StringCast;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;

final class MigrateViewAssetHelpersRector extends AbstractRector
{
    /** @var array<string, class-string> */
    private const array HELPERS = [
        'headLink' => HeadLink::class,
        'headScript' => HeadScript::class,
        'inlineScript' => InlineScript::class,
    ];

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Migrate Laminas View 2 link and script helpers to the View 3 API', [
            new CodeSample(
                <<<'BEFORE'
                $view->headLink()->appendStylesheet('/print.css', 'print');
                $view->headScript()->appendFile('/app.js', 'module', ['defer' => true]);
                BEFORE,
                <<<'AFTER'
                $view->headLink()->appendStylesheet('/print.css', ['media' => 'print']);
                $view->headScript()->appendFile('/app.js', ['type' => 'module', 'defer' => true]);
                AFTER,
            ),
        ]);
    }

    /** @return list<class-string<Node>> */
    public function getNodeTypes(): array
    {
        return [MethodCall::class, NullsafeMethodCall::class, FuncCall::class];
    }

    /** @param MethodCall|NullsafeMethodCall|FuncCall $node */
    public function refactor(Node $node): ?Node
    {
        if ($node->args === [] || $node->isFirstClassCallable()) {
            return null;
        }

        if ($node instanceof FuncCall) {
            if (!$node->name instanceof Expr) {
                return null;
            }

            return $this->refactorInvocation($node, $this->helperFor($node->name));
        }

        if (!$node->name instanceof Identifier) {
            return null;
        }

        $method = $node->name->toString();
        if (isset(self::HELPERS[$method]) && $this->isRenderer($node->var)) {
            return $this->refactorInvocation($node, self::HELPERS[$method]);
        }

        if ($method === '__invoke') {
            return $this->refactorInvocation($node, $this->helperFor($node->var));
        }

        if ($method === 'captureStart') {
            return $this->isScript($this->helperFor($node->var)) ? $this->refactorCapture($node) : null;
        }

        if (preg_match('/^(append|prepend|set)(Stylesheet|Alternate|Prev|Next|File|Script)$/', $method, $match) !== 1) {
            return null;
        }

        $helper = $this->helperFor($node->var);
        if ($helper === HeadLink::class) {
            return $this->refactorLink($node, $match[1], $match[2]);
        }

        if (!$this->isScript($helper) || !in_array($match[2], ['File', 'Script'], true) || count($node->args) < 2) {
            return null;
        }

        $args = $this->arguments($node, [$match[2] === 'File' ? 'src' : 'script', 'type', 'attrs']);
        if ($args === null || !isset($args[0], $args[1])) {
            return null;
        }

        $type = $args[1]->value;
        if (!isset($args[2]) && !$this->getType($type)->isString()->yes()
            && !$this->isNull($type) && !$this->isDefaultScriptType($type)
        ) {
            return null;
        }

        $attributes = $this->scriptAttributes($type, $args[2]->value ?? null);
        return $attributes === null ? null : $this->replaceCall($node, $method, [$args[0], new Arg($attributes)]);
    }

    private function refactorLink(MethodCall|NullsafeMethodCall $node, string $action, string $kind): ?Node
    {
        if (!in_array($kind, ['Stylesheet', 'Alternate', 'Prev', 'Next'], true)) {
            return null;
        }

        $parameters = match ($kind) {
            'Stylesheet' => ['href', 'media', 'conditionalStylesheet', 'extras'],
            'Alternate' => ['href', 'type', 'title', 'extras'],
            default => ['href'],
        };
        $args = $this->arguments($node, $parameters);
        if ($args === null || !isset($args[0])) {
            return null;
        }

        $href = $args[0]->value;
        if ($kind === 'Stylesheet') {
            if (count($args) === 1 || !$this->isDisabledCondition($args[2]->value ?? null)) {
                return null;
            }

            $media = $args[1]->value ?? new String_('screen');
            $mediaType = $this->getType($media);
            if ($mediaType->isArray()->yes()) {
                // In the two-argument form, an associative array already uses the new API.
                if (count($args) === 2 && (!$mediaType->isList()->yes() || !$mediaType->isIterableAtLeastOnce()->yes())) {
                    return null;
                }
                $media = $this->mediaList($media);
            } elseif (!$mediaType->isString()->yes()) {
                if (!$mediaType->isScalar()->yes() && !$this->isNull($media)) {
                    return null;
                }
                $media = new StringCast($media);
            }

            $attributes = $this->attributes(['media' => $media], $args[3]->value ?? null);
            return $this->replaceCall($node, $action . $kind, [$args[0], new Arg($attributes)]);
        }

        $values = ['rel' => new String_(strtolower($kind)), 'href' => $href];
        if ($kind === 'Alternate') {
            if (!isset($args[1], $args[2])) {
                return null;
            }

            $values += ['type' => $args[1]->value, 'title' => $args[2]->value];
        }

        return $this->replaceCall($node, $action, [
            new Arg($this->attributes($values, $args[3]->value ?? null)),
        ]);
    }

    private function refactorInvocation(MethodCall|NullsafeMethodCall|FuncCall $node, ?string $helper): ?Node
    {
        if ($helper === HeadLink::class) {
            $args = $this->arguments($node, ['attributes', 'placement']);
            if ($args === null || !isset($args[0])) {
                return null;
            }

            $placement = isset($args[1]) ? $this->placement($args[1]->value) : 'Append';
            $jieldAccessor = !$node instanceof FuncCall
                && $this->isName($node->name, 'headLink')
                && $this->isInstanceOf($node->var, JieldPhpRenderer::class);
            if ($placement === null || (!isset($args[1]) && !$jieldAccessor)) {
                return null;
            }

            if ($this->isNull($args[0]->value)) {
                $node->args = [];
                return $node;
            }

            // The old invoker accepted null. Only move known arrays to append/prepend/set.
            if (!$this->getType($args[0]->value)->isArray()->yes()) {
                return null;
            }

            $argument = clone $args[0];
            $argument->name = null;
            return $this->invokeThenCall($node, strtolower($placement), [$argument]);
        }

        if (!$this->isScript($helper)) {
            return null;
        }

        $args = $this->arguments($node, ['mode', 'spec', 'placement', 'attrs', 'type']);
        if ($args === null || !isset($args[1]) || !$this->getType($args[1]->value)->isString()->yes()) {
            return null;
        }

        $mode = isset($args[0]) ? $this->legacyConstant($args[0]->value, [HeadScript::class, InlineScript::class]) : 'FILE';
        $placement = isset($args[2]) ? $this->placement($args[2]->value, ignoreCase: true) : 'Append';
        if (!in_array(strtoupper($mode ?? ''), ['FILE', 'SCRIPT'], true) || $placement === null) {
            return null;
        }

        $attributes = $this->scriptAttributes($args[4]->value ?? null, $args[3]->value ?? null, attrsFirst: true);
        if ($attributes === null) {
            return null;
        }

        $arguments = [new Arg($args[1]->value)];
        if (!$attributes instanceof Array_ || $attributes->items !== []) {
            $arguments[] = new Arg($attributes);
        }

        return $this->invokeThenCall($node, strtolower($placement) . ucfirst(strtolower($mode)), $arguments);
    }

    private function refactorCapture(MethodCall|NullsafeMethodCall $node): ?Node
    {
        $args = $this->arguments($node, ['captureType', 'type', 'attrs']);
        if ($args === null) {
            return null;
        }

        $placement = isset($args[0]) ? $this->placement($args[0]->value) : 'Append';
        $attributes = $this->scriptAttributes($args[1]->value ?? null, $args[2]->value ?? null);
        if ($placement === null || $attributes === null) {
            return null;
        }

        $arguments = [new Arg(new ClassConstFetch(new FullyQualified(Position::class), $placement))];
        if (!$attributes instanceof Array_ || $attributes->items !== []) {
            $arguments[] = new Arg($attributes);
        }

        return $this->replaceCall($node, 'captureStart', $arguments);
    }

    private function mediaList(Expr $media): Expr
    {
        if ($media instanceof Array_ && $media->items !== []) {
            $values = [];
            foreach ($media->items as $item) {
                if (!$item->value instanceof String_ || $item->unpack || $item->key !== null || $item->getComments() !== []) {
                    break;
                }
                $values[] = $item->value->value;
            }

            if (count($values) === count($media->items)) {
                return new String_(implode(',', $values));
            }
        }

        return new FuncCall(new FullyQualified('implode'), [new Arg(new String_(',')), new Arg($media)]);
    }

    /** @param array<string, Expr> $values */
    private function attributes(array $values, ?Expr $extras): Expr
    {
        $items = [];
        foreach ($values as $key => $value) {
            $items[] = new ArrayItem($value, new String_($key));
        }

        if ($extras === null || $this->isNull($extras)) {
            return new Array_($items);
        }

        if ($extras instanceof Array_) {
            foreach ($extras->items as $item) {
                if (!$item->key instanceof String_ || isset($values[strtolower($item->key->value)])) {
                    return new Plus(new Array_($items), $extras);
                }
            }

            return new Array_([...$items, ...$extras->items], $extras->getAttributes());
        }

        return new Plus(new Array_($items), new ArrayCast($extras));
    }

    private function scriptAttributes(?Expr $type, ?Expr $extras, bool $attrsFirst = false): ?Expr
    {
        $values = [];
        if ($type !== null && !$this->isNull($type)) {
            $type = $this->isDefaultScriptType($type) ? new String_('text/javascript') : $type;
            $values['type'] = $this->getType($type)->isString()->yes() ? $type : new StringCast($type);
        }

        if ($extras instanceof Array_) {
            $extras = clone $extras;
            foreach ($extras->items as $index => $item) {
                $key = $item->key instanceof String_ ? strtolower($item->key->value) : null;
                if ($key === 'conditional' && !$this->isDisabledCondition($item->value)) {
                    return null;
                }
                if ($key === 'noescape' && !$item->value instanceof Scalar && !$item->value instanceof ConstFetch) {
                    return null;
                }
                if (in_array($key, ['conditional', 'noescape'], true)) {
                    unset($extras->items[$index]);
                }
            }
            $extras->items = array_values($extras->items);
        }

        if ($attrsFirst && $values !== [] && $extras !== null && !$this->isNull($extras)
            && (!$extras instanceof Array_ || $extras->items !== [])
        ) {
            $items = $extras instanceof Array_ ? $extras->items : [new ArrayItem(new ArrayCast($extras), unpack: true)];
            $items[] = new ArrayItem($values['type'], new String_('type'));

            return new Array_($items, $extras instanceof Array_ ? $extras->getAttributes() : []);
        }

        return $this->attributes($values, $extras);
    }

    /**
     * @param list<string> $parameters
     * @return array<int, Arg>|null
     */
    private function arguments(MethodCall|NullsafeMethodCall|FuncCall $node, array $parameters): ?array
    {
        $arguments = [];
        $last = -1;
        foreach ($node->getArgs() as $index => $argument) {
            $position = $argument->name === null ? $index : array_search($argument->name->toString(), $parameters, true);
            if ($argument->byRef || $argument->unpack || $position === false || $position <= $last
                || !isset($parameters[$position])
            ) {
                return null;
            }

            $arguments[$position] = $argument;
            $last = $position;
        }

        return $arguments;
    }

    /** @param list<Arg> $args */
    private function replaceCall(MethodCall|NullsafeMethodCall $node, string $method, array $args): Node
    {
        foreach ($args as $index => $argument) {
            if ($argument->name !== null) {
                $args[$index] = clone $argument;
                $args[$index]->name = null;
            }
        }

        $node->name = new Identifier($method);
        $node->args = $args;
        return $node;
    }

    /** @param list<Arg> $args */
    private function invokeThenCall(MethodCall|NullsafeMethodCall|FuncCall $node, string $method, array $args): MethodCall
    {
        $accessor = clone $node;
        $accessor->args = [];
        $call = new MethodCall($accessor, $method, $args);
        $call->setAttribute('comments', $node->getComments());

        return $call;
    }

    private function helperFor(Expr $receiver): ?string
    {
        if ($receiver instanceof MethodCall || $receiver instanceof NullsafeMethodCall) {
            if ($receiver->name instanceof Identifier && $this->isRenderer($receiver->var)) {
                $helper = self::HELPERS[$receiver->name->toString()] ?? null;
                if ($helper !== null) {
                    return $helper;
                }
            }
        }

        foreach (self::HELPERS + ['javascript' => AbstractJavascriptHelper::class] as $helper) {
            if ($this->isInstanceOf($receiver, $helper)) {
                return $helper;
            }
        }

        return null;
    }

    private function isRenderer(Expr $receiver): bool
    {
        foreach ([JieldPhpRenderer::class, PhpRenderer::class, Template::class, TwigRenderer::class, 'ZfcTwig\View\TwigRenderer'] as $class) {
            if ($this->isInstanceOf($receiver, $class)) {
                return true;
            }
        }

        $scope = $receiver->getAttribute(AttributeKey::SCOPE);
        return $receiver instanceof Variable && $receiver->name === 'this'
            && $scope instanceof Scope && !$scope->isInClass()
            && str_ends_with($this->getFile()->getFilePath(), '.phtml');
    }

    private function isInstanceOf(Expr $receiver, string $class): bool
    {
        $type = TypeCombinator::removeNull($this->getType($receiver));
        return !$type instanceof NeverType && (new ObjectType($class))->isSuperTypeOf($type)->yes();
    }

    private function isScript(?string $helper): bool
    {
        return in_array($helper, [HeadScript::class, InlineScript::class, AbstractJavascriptHelper::class], true);
    }

    private function isNull(Expr $value): bool
    {
        return $value instanceof ConstFetch && $this->isName($value->name, 'null');
    }

    private function isDisabledCondition(?Expr $value): bool
    {
        return $value === null || ($value instanceof ConstFetch && $this->isNames($value->name, ['false', 'null']))
            || ($value instanceof String_ && in_array($value->value, ['', '0'], true));
    }

    private function isDefaultScriptType(Expr $value): bool
    {
        return $value instanceof ClassConstFetch
            && $this->legacyConstant($value, [HeadScript::class, InlineScript::class]) === 'DEFAULT_SCRIPT_TYPE';
    }

    private function placement(Expr $value, bool $ignoreCase = false): ?string
    {
        $placement = $this->legacyConstant($value, [
            HeadLink::class, HeadScript::class, InlineScript::class,
            'Laminas\View\Helper\Placeholder\Container\AbstractContainer',
        ]);

        return match ($ignoreCase ? strtoupper($placement ?? '') : $placement) {
            'APPEND' => 'Append',
            'PREPEND' => 'Prepend',
            'SET' => 'Set',
            default => null,
        };
    }

    /** @param list<string> $classes */
    private function legacyConstant(Expr $value, array $classes): ?string
    {
        if ($value instanceof String_) {
            return $value->value;
        }

        if ($value instanceof ClassConstFetch && $value->class instanceof Node\Name
            && $value->name instanceof Identifier && $this->isNames($value->class, $classes)
        ) {
            return $value->name->toString();
        }

        return null;
    }
}
