<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Provider;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionMethod;
use ReflectionProperty;
use Reflector;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Naming\CaseInsensitiveName;
use ShipMonk\PHPStan\DeadCode\Reflection\ReflectionHelper;
use SplFileInfo;
use function ucfirst;

final class BuiltinUsageProvider extends ReflectionBasedMemberUsageProvider implements ActivatableUsageProvider
{

    /**
     * These SplFileInfo methods take a class name. PHP creates an object of that class and calls its constructor.
     */
    private const SPL_FILE_INFO_CLASS_METHODS = [
        'setInfoClass',
        'setFileClass',
        'getFileInfo',
        'getPathInfo',
    ];

    public function __construct(
        private readonly bool $enabled,
    )
    {
    }

    public function getUsages(
        Node $node,
        Scope $scope,
    ): array
    {
        if ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) {
            return $this->getConstructorUsages($node, $scope);
        }

        return parent::getUsages($node, $scope);
    }

    public function shouldMarkMethodAsUsed(ReflectionMethod $method): ?VirtualUsageData
    {
        if ($method->isConstructor()) {
            return null; // PHP does not call a constructor only because it overrides a builtin one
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
     * @return list<ClassMethodUsage>
     */
    private function getConstructorUsages(
        MethodCall|NullsafeMethodCall $node,
        Scope $scope,
    ): array
    {
        if (!$node->name instanceof Identifier || !CaseInsensitiveName::isOneOf($node->name->toString(), self::SPL_FILE_INFO_CLASS_METHODS)) {
            return [];
        }

        $classArg = $node->getArgs()[0] ?? null;

        if ($classArg === null || !$this->isSplFileInfoCall($node, $scope)) {
            return [];
        }

        $usages = [];

        foreach ($scope->getType($classArg->value)->getClassStringObjectType()->getObjectClassReflections() as $classReflection) {
            $usages[] = new ClassMethodUsage(
                UsageOrigin::createRegular($node, $scope),
                new ClassMethodRef(
                    $classReflection->getName(),
                    '__construct',
                    possibleDescendant: !$classReflection->isFinalByKeyword(),
                ),
            );
        }

        return $usages;
    }

    private function isSplFileInfoCall(
        MethodCall|NullsafeMethodCall $node,
        Scope $scope,
    ): bool
    {
        foreach ($scope->getType($node->var)->getObjectClassReflections() as $classReflection) {
            if ($classReflection->is(SplFileInfo::class)) {
                return true;
            }
        }

        return false;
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
