<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Provider;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\TrinaryLogic;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionEnum;
use ReflectionEnumUnitCase;
use ReflectionMethod;
use ReflectionProperty;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Graph\ClassConstantRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassConstantUsage;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMemberUsage;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyUsage;
use ShipMonk\PHPStan\DeadCode\Graph\ClassRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use function array_merge;

abstract class ReflectionBasedMemberUsageProvider implements MemberUsageProvider
{

    /**
     * @return list<ClassMemberUsage>
     */
    public function getUsages(
        Node $node,
        Scope $scope,
    ): array
    {
        if ($node instanceof InClassNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
            $classReflection = $node->getClassReflection();

            return array_merge(
                $this->getClassUsages($classReflection),
                $this->getMethodUsages($classReflection),
                $this->getConstantUsages($classReflection),
                $this->getEnumCaseUsages($classReflection),
                $this->getPropertyUsages($classReflection),
            );
        }

        return [];
    }

    /**
     * Marks the class-like itself as used, even when no code refers to it.
     * Use this for a class that some tool finds on its own, for example by a directory scan or from a config file.
     *
     * @param ReflectionClass<object> $class
     */
    protected function shouldMarkClassAsUsed(ReflectionClass $class): ?VirtualUsageData
    {
        return null; // Expected to be overridden by subclasses.
    }

    protected function shouldMarkMethodAsUsed(ReflectionMethod $method): ?VirtualUsageData
    {
        return null; // Expected to be overridden by subclasses.
    }

    protected function shouldMarkConstantAsUsed(ReflectionClassConstant $constant): ?VirtualUsageData
    {
        return null; // Expected to be overridden by subclasses.
    }

    protected function shouldMarkEnumCaseAsUsed(ReflectionEnumUnitCase $enumCase): ?VirtualUsageData
    {
        return null; // Expected to be overridden by subclasses.
    }

    protected function shouldMarkPropertyAsRead(ReflectionProperty $property): ?VirtualUsageData
    {
        return null; // Expected to be overridden by subclasses.
    }

    protected function shouldMarkPropertyAsWritten(ReflectionProperty $property): ?VirtualUsageData
    {
        return null; // Expected to be overridden by subclasses.
    }

    /**
     * @return list<ClassUsage>
     */
    private function getClassUsages(ClassReflection $classReflection): array
    {
        $nativeClassReflection = $classReflection->getNativeReflection();
        $usage = $this->shouldMarkClassAsUsed($nativeClassReflection);

        if ($usage === null) {
            return [];
        }

        return [
            new ClassUsage(
                UsageOrigin::createVirtual($this, $usage),
                new ClassRef($nativeClassReflection->getName()),
            ),
        ];
    }

    /**
     * @return list<ClassMethodUsage>
     */
    private function getMethodUsages(ClassReflection $classReflection): array
    {
        $nativeClassReflection = $classReflection->getNativeReflection();
        $className = $nativeClassReflection->getName();

        $usages = [];

        foreach ($nativeClassReflection->getMethods() as $nativeMethodReflection) {
            if ($nativeMethodReflection->getDeclaringClass()->getName() !== $className) {
                continue; // skip methods from ancestors
            }

            $usage = $this->shouldMarkMethodAsUsed($nativeMethodReflection);

            if ($usage !== null) {
                $usages[] = $this->createMethodUsage($nativeMethodReflection, $usage);
            }
        }

        return $usages;
    }

    /**
     * @return list<ClassConstantUsage>
     */
    private function getConstantUsages(ClassReflection $classReflection): array
    {
        $nativeClassReflection = $classReflection->getNativeReflection();
        $className = $nativeClassReflection->getName();

        $usages = [];

        foreach ($nativeClassReflection->getReflectionConstants() as $nativeConstantReflection) {
            if ($nativeConstantReflection->getDeclaringClass()->getName() !== $className) {
                continue; // skip constants from ancestors
            }

            if ($nativeConstantReflection->isEnumCase()) {
                continue; // handled separately
            }

            $usage = $this->shouldMarkConstantAsUsed($nativeConstantReflection);

            if ($usage !== null) {
                $usages[] = $this->createConstantUsage($nativeConstantReflection, $usage);
            }
        }

        return $usages;
    }

    /**
     * @return list<ClassConstantUsage>
     */
    private function getEnumCaseUsages(ClassReflection $classReflection): array
    {
        $nativeClassReflection = $classReflection->getNativeReflection();

        if (!$nativeClassReflection instanceof ReflectionEnum) {
            return [];
        }

        $usages = [];

        foreach ($nativeClassReflection->getCases() as $nativeEnumCaseReflection) {
            $usage = $this->shouldMarkEnumCaseAsUsed($nativeEnumCaseReflection);

            if ($usage !== null) {
                $usages[] = $this->createEnumCaseUsage($nativeEnumCaseReflection, $usage);
            }
        }

        return $usages;
    }

    /**
     * @return list<ClassPropertyUsage>
     */
    private function getPropertyUsages(ClassReflection $classReflection): array
    {
        $nativeClassReflection = $classReflection->getNativeReflection();
        $className = $nativeClassReflection->getName();

        $usages = [];

        foreach ($nativeClassReflection->getProperties() as $nativePropertyReflection) {
            if ($nativePropertyReflection->getDeclaringClass()->getName() !== $className) {
                continue; // skip properties from ancestors
            }

            $readUsage = $this->shouldMarkPropertyAsRead($nativePropertyReflection);
            $writeUsage = $this->shouldMarkPropertyAsWritten($nativePropertyReflection);

            if ($readUsage !== null) {
                $usages[] = $this->createPropertyUsage($nativePropertyReflection, $readUsage, AccessType::READ);
            }
            if ($writeUsage !== null) {
                $usages[] = $this->createPropertyUsage($nativePropertyReflection, $writeUsage, AccessType::WRITE);
            }
        }

        return $usages;
    }

    private function createConstantUsage(
        ReflectionClassConstant $constantReflection,
        VirtualUsageData $data,
    ): ClassConstantUsage
    {
        return new ClassConstantUsage(
            UsageOrigin::createVirtual($this, $data),
            new ClassConstantRef(
                $constantReflection->getDeclaringClass()->getName(),
                $constantReflection->getName(),
                possibleDescendant: false,
                isEnumCase: TrinaryLogic::createNo(),
            ),
        );
    }

    private function createMethodUsage(
        ReflectionMethod $methodReflection,
        VirtualUsageData $data,
    ): ClassMethodUsage
    {
        return new ClassMethodUsage(
            UsageOrigin::createVirtual($this, $data),
            new ClassMethodRef(
                $methodReflection->getDeclaringClass()->getName(),
                $methodReflection->getName(),
                possibleDescendant: false,
            ),
        );
    }

    private function createEnumCaseUsage(
        ReflectionEnumUnitCase $enumCaseReflection,
        VirtualUsageData $usage,
    ): ClassConstantUsage
    {
        return new ClassConstantUsage(
            UsageOrigin::createVirtual($this, $usage),
            new ClassConstantRef(
                $enumCaseReflection->getDeclaringClass()->getName(),
                $enumCaseReflection->getName(),
                possibleDescendant: false,
                isEnumCase: TrinaryLogic::createYes(),
            ),
        );
    }

    private function createPropertyUsage(
        ReflectionProperty $propertyReflection,
        VirtualUsageData $data,
        AccessType $accessType,
    ): ClassPropertyUsage
    {
        return new ClassPropertyUsage(
            UsageOrigin::createVirtual($this, $data),
            new ClassPropertyRef(
                $propertyReflection->getDeclaringClass()->getName(),
                $propertyReflection->getName(),
                possibleDescendant: false,
            ),
            $accessType,
        );
    }

}
