<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Collector;

use PhpParser\Node;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\ClassMethodsNode;
use ShipMonk\PHPStan\DeadCode\Cache\UsageCacheStorage;
use ShipMonk\PHPStan\DeadCode\Enum\MemberType;
use ShipMonk\PHPStan\DeadCode\Enum\Visibility;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMemberRef;
use ShipMonk\PHPStan\DeadCode\Graph\CollectedUsage;

/**
 * @phpstan-require-implements Collector
 */
trait BufferedUsageCollector
{

    /**
     * @var list<CollectedUsage>
     */
    private array $usages = [];

    private UsageCacheStorage $usageCacheStorage;

    /**
     * @return non-empty-list<string>|null
     */
    private function tryFlushBuffer(
        Node $node,
        Scope $scope,
    ): ?array
    {
        if ($this->usages !== [] && (!$scope->isInClass() || $node instanceof ClassMethodsNode)) { // @phpstan-ignore phpstanApi.instanceofAssumption
            try {
                return $this->usageCacheStorage->pack($this->usages, $scope->getFile());
            } finally {
                $this->usages = [];
            }
        }

        return null;
    }

    /**
     * PHPStan reports a private member that code reaches through static:: as unsafe, unless the class is final.
     * A descendant can declare the same member, and the access then fails.
     *
     * @return Visibility::*
     */
    private function getMinimalVisibilityOfStaticAccess(
        Node $classNode,
        Scope $scope,
    ): int
    {
        if (!$classNode instanceof Name || $classNode->toLowerString() !== 'static') {
            return Visibility::PRIVATE;
        }

        $classReflection = $scope->getClassReflection();

        return $classReflection !== null && $classReflection->isFinal()
            ? Visibility::PRIVATE
            : Visibility::PROTECTED;
    }

    /**
     * Code of a trait runs in the scope of the class that uses the trait, so it can reach private members of that class.
     * PHPStan does not see such usage of a private member and reports the member as unused.
     * So a member that the trait does not declare itself must stay protected at least.
     *
     * @param ClassMemberRef<?string, ?string> $memberRef
     * @param Visibility::* $minimalVisibility
     * @return Visibility::*
     */
    private function limitByTraitAccess(
        int $minimalVisibility,
        ClassMemberRef $memberRef,
        Scope $scope,
    ): int
    {
        if ($minimalVisibility !== Visibility::PRIVATE || !$scope->isInTrait()) {
            return $minimalVisibility;
        }

        $memberName = $memberRef->getMemberName();
        $classReflection = $scope->getClassReflection();

        if ($memberName === null || $classReflection === null || $memberRef->getClassName() !== $classReflection->getName()) {
            return $minimalVisibility;
        }

        $traitReflection = $scope->getTraitReflection();
        $declaredInTrait = match ($memberRef->getMemberType()) {
            MemberType::METHOD => $traitReflection->hasNativeMethod($memberName),
            MemberType::PROPERTY => $traitReflection->hasNativeProperty($memberName),
            MemberType::CONSTANT => $traitReflection->hasConstant($memberName),
        };

        return $declaredInTrait ? Visibility::PRIVATE : Visibility::PROTECTED;
    }

}
