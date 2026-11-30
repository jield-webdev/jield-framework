<?php

declare(strict_types=1);

namespace Jield\PHPStan;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\Entity;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

final class RepositoryReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    public function __construct(
        private readonly ReflectionProvider $reflectionProvider,
    ) {
    }

    public function getClass(): string
    {
        return EntityManagerInterface::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === 'getRepository';
    }

    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope,
    ): ?Type {
        $argument = $methodCall->getArgs()[0] ?? null;
        if ($argument === null || $argument->unpack) {
            return null;
        }

        $entityName = $this->getConstantString($scope->getType($argument->value));
        if ($entityName === null || !$this->reflectionProvider->hasClass($entityName)) {
            return null;
        }

        $entity = $this->reflectionProvider->getClass($entityName);
        foreach ($entity->getAttributes() as $attribute) {
            if ($attribute->getName() !== Entity::class) {
                continue;
            }

            $repositoryName = $this->getConstantString($attribute->getArgumentTypes()['repositoryClass'] ?? null);
            if ($repositoryName === null) {
                return null;
            }

            $repository = new ObjectType($repositoryName);
            if (!$repository->isInstanceOf(EntityRepository::class)->yes()) {
                return null;
            }

            // Keep the entity type for inherited methods such as find() and findBy().
            $entityType = new ObjectType($entity->getName());
            return TypeCombinator::intersect(
                $repository,
                new GenericObjectType(EntityRepository::class, [$entityType]),
            );
        }

        return null;
    }

    private function getConstantString(?Type $type): ?string
    {
        if ($type === null) {
            return null;
        }

        $strings = $type->getConstantStrings();
        if (count($strings) !== 1 || !$type->equals($strings[0])) {
            return null;
        }

        return $strings[0]->getValue();
    }
}
