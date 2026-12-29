<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Visibility;

use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\TrinaryLogic;
use ReflectionException;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Enum\ClassLikeKind;
use ShipMonk\PHPStan\DeadCode\Enum\MemberType;
use ShipMonk\PHPStan\DeadCode\Enum\Visibility;
use ShipMonk\PHPStan\DeadCode\Graph\ClassConstantRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyRef;
use ShipMonk\PHPStan\DeadCode\Hierarchy\ClassHierarchy;
use function array_key_exists;
use function array_keys;
use function array_pop;
use function in_array;
use function min;
use function str_starts_with;
use function strcasecmp;

/**
 * Finds members with a wider visibility than their usages need.
 *
 * The required visibility of a member is the widest of:
 * - the access level of each usage (the relation of the usage origin class to the class that holds the member)
 * - the floor that the class hierarchy sets (a parent, an interface or a descendant declares the same member)
 *
 * A trait member lives in each class that uses the trait. That class is the holder.
 *
 * @phpstan-type MemberDefinition array{line: int, visibility: int-mask-of<Visibility::*>, abstract?: bool, asymmetric?: bool, ...}
 * @phpstan-type TypeDefinition array{
 *      kind: value-of<ClassLikeKind>,
 *      file: string,
 *      constants: array<string, MemberDefinition>,
 *      properties: array<string, MemberDefinition>,
 *      methods: array<string, MemberDefinition>,
 *      parents: array<string, null>,
 *      traits: array<string, array{excluded?: list<string>, aliases?: array<string, string>}>,
 *      interfaces: array<string, null>,
 *      ...
 * }
 */
final class UselessVisibilityAnalyser
{

    public const IDENTIFIER_METHOD = 'shipmonk.uselessVisibility.method';
    public const IDENTIFIER_CONSTANT = 'shipmonk.uselessVisibility.constant';
    public const IDENTIFIER_PROPERTY = 'shipmonk.uselessVisibility.property';

    private const NO_FLOOR = Visibility::PRIVATE;

    /**
     * @var array<string, TypeDefinition>
     */
    private array $typeDefinitions = [];

    /**
     * memberType => [host => [trait => [aliased_member_name => original_member_name]]]
     *
     * @var array<value-of<MemberType>, array<string, array<string, array<string, string>>>>
     */
    private array $traitMembers = [];

    /**
     * memberType => [trait => [original_member_name => [holder class => true]]]
     *
     * @var array<value-of<MemberType>, array<string, array<string, array<string, true>>>>|null
     */
    private ?array $traitMemberHolders = null;

    /**
     * memberType => [trait => [original_member_name => true]]
     *
     * @var array<value-of<MemberType>, array<string, array<string, true>>>
     */
    private array $aliasedTraitMembers = [];

    /**
     * trait => list of the types that use it directly
     *
     * @var array<string, list<string>>|null
     */
    private ?array $directTraitUsers = null;

    public function __construct(
        private readonly ClassHierarchy $classHierarchy,
        private readonly ReflectionProvider $reflectionProvider,
        private readonly bool $detectMethods,
        private readonly bool $detectConstants,
        private readonly bool $detectProperties,
    )
    {
    }

    public function isEnabled(): bool
    {
        return $this->detectMethods || $this->detectConstants || $this->detectProperties;
    }

    /**
     * @param array<string, TypeDefinition> $typeDefinitions
     * @param array<value-of<MemberType>, array<string, array<string, array<string, string>>>> $traitMembers
     * @param array<string, Visibility::*> $widestAccess memberKey => the widest access level of all usages
     * @param array<string, mixed> $deadMemberKeys memberKey => anything
     * @return list<IdentifierRuleError>
     */
    public function analyse(
        array $typeDefinitions,
        array $traitMembers,
        array $widestAccess,
        array $deadMemberKeys,
    ): array
    {
        $this->typeDefinitions = $typeDefinitions;
        $this->traitMembers = $traitMembers;
        $this->traitMemberHolders = null;
        $this->aliasedTraitMembers = [];
        $this->directTraitUsers = null;

        $errors = [];

        foreach ($typeDefinitions as $typeName => $typeDefinition) {
            $kind = $typeDefinition['kind'];

            if ($kind === ClassLikeKind::INTERFACE->value) {
                continue; // interface members are always public
            }

            if ($this->detectMethods) {
                foreach ($typeDefinition['methods'] as $methodName => $methodData) {
                    $abstract = $methodData['abstract'] ?? false;

                    if ($abstract && $kind === ClassLikeKind::TRAIT->value) {
                        continue; // only a requirement for the holder, the real method lives elsewhere
                    }

                    if (str_starts_with($methodName, '__') && !in_array($methodName, ['__construct', '__clone'], true)) {
                        continue; // the engine calls magic methods
                    }

                    $keys = (new ClassMethodRef($typeName, $methodName, possibleDescendant: false))->toKeys(AccessType::READ);
                    $minimalFloor = $abstract ? Visibility::PROTECTED : self::NO_FLOOR;
                    $error = $this->analyseMember($typeName, $typeDefinition['file'], MemberType::METHOD, $methodName, $methodData, $keys, $minimalFloor, $widestAccess, $deadMemberKeys);

                    if ($error !== null) {
                        $errors[] = $error;
                    }
                }
            }

            if ($this->detectConstants) {
                foreach ($typeDefinition['constants'] as $constantName => $constantData) {
                    $keys = (new ClassConstantRef($typeName, $constantName, possibleDescendant: false, isEnumCase: TrinaryLogic::createNo()))->toKeys(AccessType::READ);
                    $error = $this->analyseMember($typeName, $typeDefinition['file'], MemberType::CONSTANT, $constantName, $constantData, $keys, self::NO_FLOOR, $widestAccess, $deadMemberKeys);

                    if ($error !== null) {
                        $errors[] = $error;
                    }
                }
            }

            if ($this->detectProperties) {
                foreach ($typeDefinition['properties'] as $propertyName => $propertyData) {
                    if ($propertyData['asymmetric'] ?? false) {
                        continue; // the set visibility limits the change, not supported
                    }

                    $propertyRef = new ClassPropertyRef($typeName, $propertyName, possibleDescendant: false);
                    $keys = [...$propertyRef->toKeys(AccessType::READ), ...$propertyRef->toKeys(AccessType::WRITE)];
                    $error = $this->analyseMember($typeName, $typeDefinition['file'], MemberType::PROPERTY, $propertyName, $propertyData, $keys, self::NO_FLOOR, $widestAccess, $deadMemberKeys);

                    if ($error !== null) {
                        $errors[] = $error;
                    }
                }
            }
        }

        $this->typeDefinitions = [];
        $this->traitMembers = [];
        $this->traitMemberHolders = null;
        $this->aliasedTraitMembers = [];
        $this->directTraitUsers = null;

        return $errors;
    }

    /**
     * @param MemberDefinition $memberData
     * @param list<string> $memberKeys
     * @param Visibility::* $minimalFloor
     * @param array<string, Visibility::*> $widestAccess
     * @param array<string, mixed> $deadMemberKeys
     */
    private function analyseMember(
        string $typeName,
        string $file,
        MemberType $memberType,
        string $memberName,
        array $memberData,
        array $memberKeys,
        int $minimalFloor,
        array $widestAccess,
        array $deadMemberKeys,
    ): ?IdentifierRuleError
    {
        $declared = $this->getEffectiveVisibility($memberData['visibility']);

        if ($declared === Visibility::PRIVATE) {
            return null;
        }

        $required = null;

        foreach ($memberKeys as $memberKey) {
            if (array_key_exists($memberKey, $deadMemberKeys)) {
                return null; // reported as dead, no need to tune its visibility
            }

            if (isset($widestAccess[$memberKey])) {
                $required = $required === null
                    ? $widestAccess[$memberKey]
                    : $this->wider($required, $widestAccess[$memberKey]);
            }
        }

        if ($required === null) {
            return null; // no known usage, nothing to base the decision on
        }

        $required = $this->wider($required, $minimalFloor);

        if (!$this->isStricter($required, $declared)) {
            return null;
        }

        $required = $this->wider($required, $this->getHierarchyFloor($typeName, $memberType, $memberName));

        if (!$this->isStricter($required, $declared)) {
            return null;
        }

        return $this->buildError($typeName, $memberType, $memberName, $declared, $required, $file, $memberData['line']);
    }

    /**
     * @return Visibility::*
     */
    private function getHierarchyFloor(
        string $typeName,
        MemberType $memberType,
        string $memberName,
    ): int
    {
        if (($this->typeDefinitions[$typeName]['kind'] ?? null) !== ClassLikeKind::TRAIT->value) {
            return $this->getHolderFloor($typeName, $memberType, $memberName);
        }

        if ($this->isTraitMemberPinned($typeName, $memberType, $memberName)) {
            return Visibility::PUBLIC;
        }

        $floor = self::NO_FLOOR;

        foreach ($this->getTraitMemberHolders($typeName, $memberType, $memberName) as $holder) {
            $floor = $this->wider($floor, $this->getHolderFloor($holder, $memberType, $memberName));

            if ($floor === Visibility::PUBLIC) {
                break;
            }
        }

        return $floor;
    }

    /**
     * @return Visibility::*
     */
    private function getHolderFloor(
        string $holder,
        MemberType $memberType,
        string $memberName,
    ): int
    {
        $floor = self::NO_FLOOR;
        $ancestors = [
            ...array_keys($this->typeDefinitions[$holder]['parents'] ?? []),
            ...array_keys($this->typeDefinitions[$holder]['interfaces'] ?? []),
        ];

        foreach ($ancestors as $ancestor) {
            $ancestorVisibility = $this->getDeclaredVisibility($ancestor, $memberType, $memberName);

            if ($ancestorVisibility === null || $ancestorVisibility === Visibility::PRIVATE) {
                continue; // a private member of an ancestor sets no limit
            }

            $floor = $this->wider($floor, $ancestorVisibility);

            if ($floor === Visibility::PUBLIC) {
                return $floor;
            }
        }

        if ($memberType === MemberType::METHOD) {
            foreach ($this->getTraitsOf($holder) as $usedTrait) {
                $traitMethod = $this->findMember($usedTrait, $memberType, $memberName);

                if ($traitMethod !== null && ($traitMethod['abstract'] ?? false)) {
                    // PHP does not check it, but the abstract method of the trait states the contract
                    $floor = $this->wider($floor, $this->getEffectiveVisibility($traitMethod['visibility']));
                }
            }
        }

        foreach ($this->classHierarchy->getClassDescendants($holder) as $descendant) {
            if ($this->getDeclaredVisibility($descendant, $memberType, $memberName) !== null) {
                return $this->wider($floor, Visibility::PROTECTED); // keep the override an override
            }
        }

        return $floor;
    }

    /**
     * Visibility of the member that the type declares itself or gets from its traits. Null when there is none.
     *
     * @return Visibility::*|null
     */
    private function getDeclaredVisibility(
        string $typeName,
        MemberType $memberType,
        string $memberName,
    ): ?int
    {
        $typeDefinition = $this->typeDefinitions[$typeName] ?? null;

        if ($typeDefinition === null) {
            return $this->getDeclaredVisibilityFromReflection($typeName, $memberType, $memberName);
        }

        $ownMember = $this->findMember($typeName, $memberType, $memberName);

        if ($ownMember !== null) {
            return $typeDefinition['kind'] === ClassLikeKind::INTERFACE->value
                ? Visibility::PUBLIC
                : $this->getEffectiveVisibility($ownMember['visibility']);
        }

        foreach ($this->traitMembers[$memberType->value][$typeName] ?? [] as $traitName => $traitMemberNames) {
            foreach ($traitMemberNames as $aliasedName => $originalName) {
                if (!$this->isSameName($memberType, $aliasedName, $memberName)) {
                    continue;
                }

                if (!isset($this->typeDefinitions[$traitName])) {
                    return $this->getDeclaredVisibilityFromReflection($traitName, $memberType, $originalName);
                }

                $traitMember = $this->findMember($traitName, $memberType, $originalName);

                if ($traitMember !== null) {
                    return $this->getEffectiveVisibility($traitMember['visibility']);
                }
            }
        }

        return null;
    }

    /**
     * For types out of the analysed paths (vendor, PHP core)
     *
     * @return Visibility::*|null
     */
    private function getDeclaredVisibilityFromReflection(
        string $typeName,
        MemberType $memberType,
        string $memberName,
    ): ?int
    {
        if (!$this->reflectionProvider->hasClass($typeName)) {
            return null;
        }

        $reflection = $this->reflectionProvider->getClass($typeName)->getNativeReflection();

        try {
            $member = match ($memberType) {
                MemberType::METHOD => $reflection->getMethod($memberName),
                MemberType::PROPERTY => $reflection->getProperty($memberName),
                MemberType::CONSTANT => $reflection->getReflectionConstant($memberName),
            };
        } catch (ReflectionException $e) {
            return null;
        }

        if ($member === false) {
            return null;
        }

        if ($member->isPrivate()) {
            return Visibility::PRIVATE;
        }

        return $member->isProtected() ? Visibility::PROTECTED : Visibility::PUBLIC;
    }

    /**
     * @return MemberDefinition|null
     */
    private function findMember(
        string $typeName,
        MemberType $memberType,
        string $memberName,
    ): ?array
    {
        $members = match ($memberType) {
            MemberType::METHOD => $this->typeDefinitions[$typeName]['methods'] ?? [],
            MemberType::PROPERTY => $this->typeDefinitions[$typeName]['properties'] ?? [],
            MemberType::CONSTANT => $this->typeDefinitions[$typeName]['constants'] ?? [],
        };

        if (isset($members[$memberName])) {
            return $members[$memberName];
        }

        if ($memberType === MemberType::METHOD) {
            foreach ($members as $name => $member) {
                if (strcasecmp($name, $memberName) === 0) {
                    return $member;
                }
            }
        }

        return null;
    }

    /**
     * The classes where the trait member lives at runtime
     *
     * @return list<string>
     */
    private function getTraitMemberHolders(
        string $traitName,
        MemberType $memberType,
        string $memberName,
    ): array
    {
        $this->indexTraitMembers();

        return array_keys($this->traitMemberHolders[$memberType->value][$traitName][$memberName] ?? []);
    }

    /**
     * True when another declaration fixes the visibility of the trait member:
     * - an alias of the trait method
     * - the same property or constant in a type that uses the trait, PHP requires equal definitions there
     */
    private function isTraitMemberPinned(
        string $traitName,
        MemberType $memberType,
        string $memberName,
    ): bool
    {
        $this->indexTraitMembers();

        if (isset($this->aliasedTraitMembers[$memberType->value][$traitName][$memberName])) {
            return true;
        }

        if ($memberType === MemberType::METHOD) {
            return false;
        }

        foreach ($this->getTraitUsers($traitName) as $user) {
            $declarations = $this->findMember($user, $memberType, $memberName) !== null ? 1 : 0;

            foreach ($this->getTraitsOf($user) as $usedTrait) {
                if ($this->declaresMember($usedTrait, $memberType, $memberName)) {
                    $declarations++;
                }
            }

            if ($declarations > 1) {
                return true;
            }
        }

        return false;
    }

    private function declaresMember(
        string $traitName,
        MemberType $memberType,
        string $memberName,
    ): bool
    {
        if (isset($this->typeDefinitions[$traitName])) {
            return $this->findMember($traitName, $memberType, $memberName) !== null;
        }

        return $this->getDeclaredVisibilityFromReflection($traitName, $memberType, $memberName) !== null;
    }

    /**
     * All types that use the trait, also through another trait
     *
     * @return list<string>
     */
    private function getTraitUsers(string $traitName): array
    {
        if ($this->directTraitUsers === null) {
            $this->directTraitUsers = [];

            foreach ($this->typeDefinitions as $typeName => $typeDefinition) {
                foreach ($typeDefinition['traits'] as $usedTrait => $adaptations) {
                    $this->directTraitUsers[$usedTrait][] = $typeName;
                }
            }
        }

        $users = [];
        $queue = [$traitName];

        while ($queue !== []) {
            $current = array_pop($queue);

            foreach ($this->directTraitUsers[$current] ?? [] as $user) {
                if (isset($users[$user])) {
                    continue;
                }

                $users[$user] = true;
                $queue[] = $user;
            }
        }

        return array_keys($users);
    }

    /**
     * All traits of the type, also the nested ones
     *
     * @return list<string>
     */
    private function getTraitsOf(string $typeName): array
    {
        $traits = [];
        $queue = [$typeName];

        while ($queue !== []) {
            $current = array_pop($queue);

            foreach (array_keys($this->typeDefinitions[$current]['traits'] ?? []) as $usedTrait) {
                if (isset($traits[$usedTrait])) {
                    continue;
                }

                $traits[$usedTrait] = true;
                $queue[] = $usedTrait;
            }
        }

        return array_keys($traits);
    }

    private function indexTraitMembers(): void
    {
        if ($this->traitMemberHolders !== null) {
            return;
        }

        $this->traitMemberHolders = [];

        foreach ($this->traitMembers as $memberType => $hosts) {
            foreach ($hosts as $host => $traits) {
                $hostIsTrait = ($this->typeDefinitions[$host]['kind'] ?? null) === ClassLikeKind::TRAIT->value;

                foreach ($traits as $traitName => $memberNames) {
                    foreach ($memberNames as $aliasedName => $originalName) {
                        if ($aliasedName !== $originalName) {
                            $this->aliasedTraitMembers[$memberType][$traitName][$originalName] = true;
                        }

                        if (!$hostIsTrait) {
                            $this->traitMemberHolders[$memberType][$traitName][$originalName][$host] = true;
                        }
                    }
                }
            }
        }
    }

    private function isSameName(
        MemberType $memberType,
        string $name,
        string $otherName,
    ): bool
    {
        return $name === $otherName
            || ($memberType === MemberType::METHOD && strcasecmp($name, $otherName) === 0);
    }

    /**
     * @param int-mask-of<Visibility::*> $visibility
     * @return Visibility::*
     */
    private function getEffectiveVisibility(int $visibility): int
    {
        if (($visibility & Visibility::PRIVATE) !== 0) {
            return Visibility::PRIVATE;
        }

        if (($visibility & Visibility::PROTECTED) !== 0) {
            return Visibility::PROTECTED;
        }

        return Visibility::PUBLIC; // also the default without a modifier
    }

    /**
     * @param Visibility::* $a
     * @param Visibility::* $b
     * @return Visibility::*
     */
    private function wider(
        int $a,
        int $b,
    ): int
    {
        return min($a, $b); // PUBLIC < PROTECTED < PRIVATE
    }

    /**
     * @param Visibility::* $a
     * @param Visibility::* $b
     */
    private function isStricter(
        int $a,
        int $b,
    ): bool
    {
        return $a > $b;
    }

    /**
     * @param Visibility::* $declared
     * @param Visibility::* $required
     */
    private function buildError(
        string $typeName,
        MemberType $memberType,
        string $memberName,
        int $declared,
        int $required,
        string $file,
        int $line,
    ): IdentifierRuleError
    {
        [$kindName, $memberHuman, $identifier] = match ($memberType) {
            MemberType::METHOD => ['Method', "{$typeName}::{$memberName}", self::IDENTIFIER_METHOD],
            MemberType::CONSTANT => ['Constant', "{$typeName}::{$memberName}", self::IDENTIFIER_CONSTANT],
            MemberType::PROPERTY => ['Property', "{$typeName}::\${$memberName}", self::IDENTIFIER_PROPERTY],
        };

        $declaredLabel = $this->getLabel($declared);
        $requiredLabel = $this->getLabel($required);

        return RuleErrorBuilder::message("{$kindName} {$memberHuman} has useless {$declaredLabel} visibility (can be {$requiredLabel})")
            ->file($file)
            ->line($line)
            ->identifier($identifier)
            ->metadata([
                'className' => $typeName,
                'memberName' => $memberName,
                'memberType' => $memberType->value,
                'newVisibility' => $required,
            ])
            ->build();
    }

    /**
     * @param Visibility::* $visibility
     */
    private function getLabel(int $visibility): string
    {
        return match ($visibility) {
            Visibility::PUBLIC => 'public',
            Visibility::PROTECTED => 'protected',
            Visibility::PRIVATE => 'private',
        };
    }

}
