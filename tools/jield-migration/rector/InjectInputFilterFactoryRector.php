<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use Jield\Form\Form;
use Jield\Form\InputFilterFactory as StandaloneFactory;
use Laminas\InputFilter\BaseInputFilter;
use Laminas\InputFilter\CollectionInputFilter;
use Laminas\InputFilter\Factory;
use Laminas\InputFilter\InputFilter;
use Laminas\InputFilter\OptionalInputFilter;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Nop;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use Rector\CodingStyle\Node\NameImporter;
use Rector\Naming\Naming\UseImportsResolver;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;

final class InjectInputFilterFactoryRector extends AbstractRector
{
    private const array FILTERS
        = [
            BaseInputFilter::class,
            InputFilter::class,
            CollectionInputFilter::class,
            OptionalInputFilter::class,
        ];

    public function __construct(
        private readonly NameImporter       $nameImporter,
        private readonly UseImportsResolver $useImportsResolver,
        private readonly ReflectionProvider $reflectionProvider,
    )
    {
    }

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Inject and pass the Laminas input filter factory', [
            new CodeSample(
                'class MyFilter extends \\Laminas\\InputFilter\\InputFilter { public function __construct() {} }',
                'class MyFilter extends \\Laminas\\InputFilter\\InputFilter { public function __construct(\\Laminas\\InputFilter\\Factory $factory) { parent::__construct($factory); } }',
            ),
        ]);
    }

    public function getNodeTypes(): array
    {
        return [Class_::class, New_::class];
    }

    /** @param Class_|New_ $node */
    public function refactor(Node $node): ?Node
    {
        return $node instanceof Class_ ? $this->updateConstructor($node) : $this->updateInstantiation($node);
    }

    private function updateConstructor(Class_ $class): ?Class_
    {
        if ($class->extends === null || (!$this->isNames($class->extends, self::FILTERS)
                && !$this->isApplicationFilter($this->getName($class->extends)))
        ) {
            return null;
        }

        $constructor = $class->getMethod('__construct');
        if ($constructor === null || $constructor->stmts === null) {
            return null;
        }

        $factory = null;
        foreach ($constructor->params as $param) {
            if ($param->type instanceof Name && $this->isName($param->type, Factory::class)) {
                $factory = $param->var;
                break;
            }
        }

        $parentConstructor = (new NodeFinder())->findFirst(
            $constructor->stmts,
            fn(Node $node): bool => $node instanceof StaticCall
                && $node->class instanceof Name
                && $this->isName($node->class, 'parent')
                && $this->isName($node->name, '__construct'),
        );
        if ($factory !== null && $parentConstructor instanceof StaticCall
            && $this->passesFactory($parentConstructor->getArgs(), $factory)
        ) {
            return null;
        }

        if ($factory === null) {
            $factory = new Variable('factory');
            array_unshift($constructor->params, new Param($factory, type: $this->importName(Factory::class)));
        }

        $argument = new Arg(new Variable($factory->name));
        if ($parentConstructor instanceof StaticCall) {
            if (!$this->passesFactory($parentConstructor->getArgs(), $factory)) {
                array_unshift($parentConstructor->args, $argument);
            }
        } else {
            array_unshift(
                $constructor->stmts,
                new Expression(new StaticCall(new Name('parent'), '__construct', [$argument])),
                new Nop(),
            );
        }

        return $class;
    }

    private function updateInstantiation(New_ $new): ?New_
    {
        if (!$new->class instanceof Name) {
            return null;
        }

        $className = $this->getName($new->class);
        $isBuiltIn = in_array($className, self::FILTERS, true);
        if (!$isBuiltIn && !$this->isApplicationFilter($className)) {
            return null;
        }

        $scope = $new->getAttribute(AttributeKey::SCOPE);
        if (!$scope instanceof Scope || $scope->getFunction() === null) {
            return null;
        }

        $args = $new->getArgs();
        if ($isBuiltIn && $args !== []) {
            return null;
        }
        foreach ($args as $arg) {
            if ($arg->unpack) {
                return null;
            }
        }
        if ($this->passesFactory($args)) {
            return null;
        }

        array_unshift($new->args, new Arg($this->resolveFactoryExpression($scope)));
        return $new;
    }

    private function isApplicationFilter(?string $className): bool
    {
        if ($className === null || !str_contains($className, '\\InputFilter\\')
            || !$this->reflectionProvider->hasClass($className)
        ) {
            return false;
        }

        $class = $this->reflectionProvider->getClass($className);
        if (!str_starts_with($class->getFileName() ?? '', dirname(__DIR__, 2) . '/module/')) {
            return false;
        }

        return $class->isSubclassOf(BaseInputFilter::class);
    }

    /** @param list<Arg> $args */
    private function passesFactory(array $args, ?Variable $factory = null): bool
    {
        foreach ($args as $arg) {
            if ($arg->name?->toString() === 'factory') {
                return true;
            }
        }
        $first = $args[0]->value ?? null;
        if ($first instanceof Variable && $factory !== null && $first->name === $factory->name) {
            return true;
        }
        return $first !== null && (new ObjectType(Factory::class))->isSuperTypeOf($this->getType($first))->yes();
    }

    private function resolveFactoryExpression(Scope $scope): Expr
    {
        $method = $scope->getFunction();
        $class  = $scope->getClassReflection();
        if ($method instanceof MethodReflection && !$method->isStatic() && $class !== null) {
            if ($this->isApplicationFilter($class->getName())) {
                return new PropertyFetch(new Variable('this'), 'factory');
            }
            if ($class->isSubclassOf(Form::class)) {
                return new MethodCall(new MethodCall(new Variable('this'), 'getFormFactory'), 'getInputFilterFactory');
            }
        }

        return new StaticCall($this->importName(StandaloneFactory::class), 'create');
    }

    /** @param class-string $class */
    private function importName(string $class): Name
    {
        $name = new FullyQualified($class);
        return $this->nameImporter->importName($name, $this->getFile(), $this->useImportsResolver->resolve()) ?? $name;
    }
}
