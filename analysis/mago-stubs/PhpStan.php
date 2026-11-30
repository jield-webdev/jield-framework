<?php

// Mago cannot read PHPStan's PHAR. These signatures cover the APIs used by the Doctrine extension.
namespace PHPStan {
    final class TrinaryLogic
    {
        public function yes(): bool {}
    }
}

namespace PHPStan\Analyser {
    use PhpParser\Node\Expr;
    use PHPStan\Type\Type;

    interface Scope
    {
        public function getType(Expr $node): Type;
    }
}

namespace PHPStan\Reflection {
    use PHPStan\Type\Type;

    interface MethodReflection
    {
        public function getName(): string;
    }

    interface ReflectionProvider
    {
        public function hasClass(string $className): bool;

        public function getClass(string $className): ClassReflection;
    }

    class ClassReflection
    {
        /** @return class-string */
        public function getName(): string {}

        /** @return list<AttributeReflection> */
        public function getAttributes(): array {}
    }

    final class AttributeReflection
    {
        public function getName(): string {}

        /** @return array<string, Type> */
        public function getArgumentTypes(): array {}
    }
}

namespace PHPStan\Type {
    use PhpParser\Node\Expr\MethodCall;
    use PHPStan\Analyser\Scope;
    use PHPStan\Reflection\MethodReflection;
    use PHPStan\TrinaryLogic;
    use PHPStan\Type\Constant\ConstantStringType;

    interface DynamicMethodReturnTypeExtension
    {
        /** @return class-string */
        public function getClass(): string;

        public function isMethodSupported(MethodReflection $methodReflection): bool;

        public function getTypeFromMethodCall(
            MethodReflection $methodReflection,
            MethodCall $methodCall,
            Scope $scope,
        ): ?Type;
    }

    interface Type
    {
        /** @return list<ConstantStringType> */
        public function getConstantStrings(): array;

        public function equals(Type $type): bool;
    }

    class ObjectType implements Type
    {
        public function __construct(string $className) {}

        public function isInstanceOf(string $className): TrinaryLogic {}

        /** @return list<ConstantStringType> */
        public function getConstantStrings(): array {}

        public function equals(Type $type): bool {}
    }

    final class TypeCombinator
    {
        public static function intersect(Type ...$types): Type {}
    }
}

namespace PHPStan\Type\Constant {
    use PHPStan\Type\Type;

    class ConstantStringType implements Type
    {
        public function getValue(): string {}

        /** @return list<ConstantStringType> */
        public function getConstantStrings(): array {}

        public function equals(Type $type): bool {}
    }
}

namespace PHPStan\Type\Generic {
    use PHPStan\Type\ObjectType;
    use PHPStan\Type\Type;

    class GenericObjectType extends ObjectType
    {
        /** @param array<int, Type> $types */
        public function __construct(string $mainType, array $types) {}
    }
}
