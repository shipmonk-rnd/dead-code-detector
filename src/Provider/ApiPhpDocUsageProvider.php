<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Provider;

use LogicException;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionEnumUnitCase;
use ReflectionException;
use ReflectionMethod;
use ReflectionProperty;
use ShipMonk\PHPStan\DeadCode\Reflection\ReflectionHelper;
use function str_contains;
use function str_starts_with;

final class ApiPhpDocUsageProvider extends ReflectionBasedMemberUsageProvider implements ActivatableUsageProvider
{

    /**
     * @param list<string> $analysedPaths
     */
    public function __construct(
        private readonly ReflectionProvider $reflectionProvider,
        private readonly bool $enabled,
        private readonly array $analysedPaths,
    )
    {
    }

    protected function shouldMarkClassAsUsed(ReflectionClass $class): ?VirtualUsageData
    {
        $reflectionClass = $this->reflectionProvider->getClass($class->getName());

        if (!$this->isOutsideAnalysedPaths($reflectionClass) && $this->isApiClass($reflectionClass)) {
            return VirtualUsageData::withNote("Class {$reflectionClass->getName()} is public @api");
        }

        return null;
    }

    public function shouldMarkMethodAsUsed(ReflectionMethod $method): ?VirtualUsageData
    {
        return $this->shouldMarkMemberAsUsed($method);
    }

    public function shouldMarkConstantAsUsed(ReflectionClassConstant $constant): ?VirtualUsageData
    {
        return $this->shouldMarkMemberAsUsed($constant);
    }

    public function shouldMarkEnumCaseAsUsed(ReflectionEnumUnitCase $enumCase): ?VirtualUsageData
    {
        return $this->shouldMarkMemberAsUsed($enumCase);
    }

    public function shouldMarkPropertyAsRead(ReflectionProperty $property): ?VirtualUsageData
    {
        return $this->shouldMarkMemberAsUsed($property);
    }

    protected function shouldMarkPropertyAsWritten(ReflectionProperty $property): ?VirtualUsageData
    {
        return $this->shouldMarkMemberAsUsed($property);
    }

    /**
     * @param ReflectionClassConstant|ReflectionMethod|ReflectionProperty $member
     */
    private function shouldMarkMemberAsUsed(object $member): ?VirtualUsageData
    {
        $reflectionClass = $this->reflectionProvider->getClass($member->getDeclaringClass()->getName());

        if ($this->isApiMember($reflectionClass, $member)) {
            return VirtualUsageData::withNote("Class {$reflectionClass->getName()} is public @api");
        }

        $memberType = ReflectionHelper::getMemberType($member);
        do {
            foreach ($reflectionClass->getInterfaces() as $interface) {
                if ($this->isApiMember($interface, $member)) {
                    return VirtualUsageData::withNote("Interface $memberType {$interface->getName()}::{$member->getName()} is public @api");
                }
            }

            foreach ($reflectionClass->getParents() as $parent) {
                if ($this->isApiMember($parent, $member)) {
                    return VirtualUsageData::withNote("Class $memberType {$parent->getName()}::{$member->getName()} is public @api");
                }
            }

            $reflectionClass = $reflectionClass->getParentClass();
        } while ($reflectionClass !== null);

        return null;
    }

    /**
     * @param ReflectionClassConstant|ReflectionMethod|ReflectionProperty $member
     */
    private function isApiMember(
        ClassReflection $reflection,
        object $member,
    ): bool
    {
        if (!$this->hasOwnMember($reflection, $member)) {
            return false;
        }

        if ($this->isOutsideAnalysedPaths($reflection)) {
            return false;
        }

        if ($this->isApiClass($reflection)) {
            return true;
        }

        return $this->isApiPhpDoc($this->getDocComment($reflection, $member));
    }

    /**
     * Reads the doc comment from native reflection.
     * PHPStan resolves the types and the inherited PHPDoc of a member before it returns the doc comment.
     *
     * @param ReflectionClassConstant|ReflectionMethod|ReflectionProperty $member
     */
    private function getDocComment(
        ClassReflection $reflection,
        object $member,
    ): string|false
    {
        $nativeReflection = $reflection->getNativeReflection();
        $memberName = $member->getName();

        try {
            $nativeMember = match (true) {
                $member instanceof ReflectionClassConstant => $nativeReflection->getReflectionConstant($memberName),
                $member instanceof ReflectionProperty => $nativeReflection->getProperty($memberName),
                default => $nativeReflection->getMethod($memberName),
            };
        } catch (ReflectionException $e) {
            throw new LogicException("Member {$reflection->getName()}::{$memberName} must exist, hasOwnMember() checked it", 0, $e);
        }

        if ($nativeMember === false) {
            throw new LogicException("Constant {$reflection->getName()}::{$memberName} must exist, hasOwnMember() checked it");
        }

        return $nativeMember->getDocComment();
    }

    /**
     * @param ReflectionClassConstant|ReflectionMethod|ReflectionProperty $member
     */
    private function hasOwnMember(
        ClassReflection $reflection,
        object $member,
    ): bool
    {
        if ($member instanceof ReflectionEnumUnitCase) {
            return ReflectionHelper::hasOwnEnumCase($reflection, $member->getName());
        }

        if ($member instanceof ReflectionClassConstant) {
            return ReflectionHelper::hasOwnConstant($reflection, $member->getName());
        }

        if ($member instanceof ReflectionProperty) {
            return ReflectionHelper::hasOwnProperty($reflection, $member->getName());
        }

        return ReflectionHelper::hasOwnMethod($reflection, $member->getName());
    }

    private function isApiClass(ClassReflection $reflection): bool
    {
        $phpDoc = $reflection->getResolvedPhpDoc();

        if ($phpDoc === null) {
            return false;
        }

        if ($this->isApiPhpDoc($phpDoc->getPhpDocString())) {
            return true;
        }

        return false;
    }

    private function isApiPhpDoc(string|false $phpDoc): bool
    {
        return $phpDoc !== false && str_contains($phpDoc, '@api');
    }

    private function isOutsideAnalysedPaths(ClassReflection $reflection): bool
    {
        $fileName = $reflection->getFileName();
        if ($fileName === null) {
            return true;
        }

        foreach ($this->analysedPaths as $path) {
            if (str_starts_with($fileName, $path)) {
                return false;
            }
        }

        return true;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

}
