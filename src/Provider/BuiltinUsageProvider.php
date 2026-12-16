<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Provider;

use ReflectionClass;
use ReflectionClassConstant;
use ReflectionMethod;
use ReflectionProperty;
use Reflector;
use ShipMonk\PHPStan\DeadCode\Naming\CaseInsensitiveName;
use ShipMonk\PHPStan\DeadCode\Reflection\ReflectionHelper;
use SplFileInfo;
use function ucfirst;

final class BuiltinUsageProvider extends ReflectionBasedMemberUsageProvider implements ActivatableUsageProvider
{

    public function __construct(
        private readonly bool $enabled,
    )
    {
    }

    public function shouldMarkMethodAsUsed(ReflectionMethod $method): ?VirtualUsageData
    {
        if ($this->isConstructor($method) && !$this->isConstructorCalledByPhp($method->getDeclaringClass())) {
            return null;
        }

        return $this->shouldMarkMemberAsUsed($method);
    }

    protected function shouldMarkConstantAsUsed(ReflectionClassConstant $constant): ?VirtualUsageData
    {
        return $this->shouldMarkMemberAsUsed($constant);
    }

    protected function shouldMarkPropertyAsRead(ReflectionProperty $property): ?VirtualUsageData
    {
        return $this->shouldMarkMemberAsUsed($property);
    }

    protected function shouldMarkPropertyAsWritten(ReflectionProperty $property): ?VirtualUsageData
    {
        return $this->shouldMarkMemberAsUsed($property);
    }

    /**
     * ReflectionMethod::isConstructor() is true also for a method named as its class, which PHP 8 does not call as a constructor
     */
    private function isConstructor(ReflectionMethod $method): bool
    {
        return CaseInsensitiveName::equals($method->getName(), '__construct');
    }

    /**
     * PHP does not call a constructor only because it overrides a builtin one.
     * SplFileInfo is the exception: setInfoClass(), setFileClass(), getFileInfo() and getPathInfo() get a class name and PHP calls its constructor.
     *
     * @param ReflectionClass<object> $class
     */
    private function isConstructorCalledByPhp(ReflectionClass $class): bool
    {
        return $class->isSubclassOf(SplFileInfo::class);
    }

    /**
     * @param ReflectionMethod|ReflectionClassConstant|ReflectionProperty $member
     */
    private function shouldMarkMemberAsUsed(Reflector $member): ?VirtualUsageData
    {
        $reflectionClass = $member->getDeclaringClass();

        do {
            if ($this->isBuiltinMember($reflectionClass, $member)) {
                return $this->createUsageNote($member);
            }

            foreach ($reflectionClass->getInterfaces() as $interface) {
                if ($this->isBuiltinMember($interface, $member)) {
                    return $this->createUsageNote($member);
                }
            }

            foreach ($reflectionClass->getTraits() as $trait) {
                if ($this->isBuiltinMember($trait, $member)) {
                    return $this->createUsageNote($member);
                }
            }

            $reflectionClass = $reflectionClass->getParentClass();
        } while ($reflectionClass !== false);

        return null;
    }

    /**
     * @param ReflectionMethod|ReflectionClassConstant|ReflectionProperty $member
     * @param ReflectionClass<object> $reflectionClass
     */
    private function isBuiltinMember(
        ReflectionClass $reflectionClass,
        Reflector $member,
    ): bool
    {
        if ($member instanceof ReflectionMethod && !$reflectionClass->hasMethod($member->getName())) {
            return false;
        }

        if ($member instanceof ReflectionClassConstant && !$reflectionClass->hasConstant($member->getName())) {
            return false;
        }

        if ($member instanceof ReflectionProperty && !$reflectionClass->hasProperty($member->getName())) {
            return false;
        }

        return $reflectionClass->getExtensionName() !== false;
    }

    /**
     * @param ReflectionMethod|ReflectionClassConstant|ReflectionProperty $member
     */
    private function createUsageNote(Reflector $member): VirtualUsageData
    {
        $memberString = ucfirst(ReflectionHelper::getMemberType($member));
        return VirtualUsageData::withNote("$memberString overrides builtin one, thus is assumed to be used by some PHP code.");
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

}
