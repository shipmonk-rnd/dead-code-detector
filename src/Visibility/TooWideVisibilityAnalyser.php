<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Visibility;

use LogicException;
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
use ShipMonk\PHPStan\DeadCode\Graph\CollectedUsage;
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
 *      traits: array<string, array{excluded?: list<string>, aliases?: array<string, string>, visibilityChanged?: list<string>}>,
 *      interfaces: array<string, null>,
 *      ...
 * }
 */
final class TooWideVisibilityAnalyser
{

    public const IDENTIFIER_METHOD = 'shipmonk.tooWideVisibility.method';
    public const IDENTIFIER_CONSTANT = 'shipmonk.tooWideVisibility.constant';
    public const IDENTIFIER_PROPERTY = 'shipmonk.tooWideVisibility.property';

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

    private bool $started = false;

    /**
     * memberKey => the widest access level of all recorded usages (public when a usage comes from an unrelated class)
     *
     * @var array<string, Visibility::*>
     */
    private array $widestAccess = [];

    /**
     * @var array<string, mixed>
     */
    private array $deadMemberKeys = [];

    /**
     * member => its visibility after all reported changes
     *
     * @var array<string, Visibility::*>
     */
    private array $newVisibility = [];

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
     * Call it before the first recordAccess().
     *
     * @param array<string, TypeDefinition> $typeDefinitions
     * @param array<value-of<MemberType>, array<string, array<string, array<string, string>>>> $traitMembers
     */
    public function start(
        array $typeDefinitions,
        array $traitMembers,
    ): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        $this->typeDefinitions = $typeDefinitions;
        $this->traitMembers = $traitMembers;
        $this->started = true;
    }

    /**
     * Keeps the widest access level that the usage needs, for each member that the usage can reach.
     *
     * @param array<string, array<string, bool>> $holdersByKey memberKey => [class that holds the member => true when a descendant of that class can reach the member]
     */
    public function recordAccess(
        CollectedUsage $collectedUsage,
        array $holdersByKey,
    ): void
    {
        if (!$this->started) {
            throw new LogicException('Call start() first.');
        }

        $memberUsage = $collectedUsage->getUsage();
        $minimalVisibility = $collectedUsage->getMinimalVisibility();
        $originClass = $memberUsage->getOrigin()->getClassName();

        foreach ($holdersByKey as $memberKey => $holders) {
            $widest = $this->widestAccess[$memberKey] ?? null;

            if ($widest === Visibility::PUBLIC) {
                continue;
            }

            foreach ($holders as $holder => $inherited) {
                $access = $minimalVisibility === Visibility::PUBLIC
                    ? Visibility::PUBLIC
                    : $this->getAccessLevel($originClass, $holder);

                if ($inherited && $access === Visibility::PRIVATE && $memberUsage->getMemberType() === MemberType::CONSTANT) {
                    $access = Visibility::PROTECTED; // a descendant does not inherit a private constant, so static::X fails there
                }

                if ($minimalVisibility < $access) {
                    $access = $minimalVisibility;
                }

                if ($widest === null || $access < $widest) {
                    $widest = $access;
                }
            }

            if ($widest !== null) {
                $this->widestAccess[$memberKey] = $widest;
            }
        }
    }

    /**
     * Reports the members that are more visible than the recorded usages and the class hierarchy need.
     *
     * @param array<string, mixed> $deadMemberKeys memberKey => anything
     * @return list<IdentifierRuleError>
     */
    public function finish(array $deadMemberKeys): array
    {
        if (!$this->isEnabled()) {
            return [];
        }

        if (!$this->started) {
            throw new LogicException('Call start() first.');
        }

        $this->traitMemberHolders = null;
        $this->aliasedTraitMembers = [];
        $this->directTraitUsers = null;
        $this->deadMemberKeys = $deadMemberKeys;
        $this->newVisibility = [];

        $errors = [];

        foreach ($this->typeDefinitions as $typeName => $typeDefinition) {
            $membersByType = [
                [MemberType::METHOD, $typeDefinition['methods']],
                [MemberType::CONSTANT, $typeDefinition['constants']],
                [MemberType::PROPERTY, $typeDefinition['properties']],
            ];

            foreach ($membersByType as [$memberType, $members]) {
                foreach ($members as $memberName => $memberData) {
                    $declared = $this->getEffectiveVisibility($memberData['visibility']);
                    $new = $this->getNewVisibility($typeName, $memberType, $memberName, $memberData);

                    if ($this->isStricter($new, $declared)) {
                        $errors[] = $this->buildError($typeName, $memberType, $memberName, $new, $typeDefinition['file'], $memberData['line']);
                    }
                }
            }
        }

        $this->started = false;
        $this->widestAccess = [];
        $this->deadMemberKeys = [];
        $this->newVisibility = [];
        $this->typeDefinitions = [];
        $this->traitMembers = [];
        $this->traitMemberHolders = null;
        $this->aliasedTraitMembers = [];
        $this->directTraitUsers = null;

        return $errors;
    }

    /**
     * The visibility that the member needs, so that code in the origin class can access it in the holder class.
     *
     * @return Visibility::*
     */
    private function getAccessLevel(
        ?string $originClass,
        string $holder,
    ): int
    {
        if ($originClass === null || str_starts_with($originClass, 'AnonymousClass')) {
            return Visibility::PUBLIC; // anonymous classes are not collected (https://github.com/phpstan/phpstan/issues/8410)
        }

        if ($originClass === $holder) {
            return Visibility::PRIVATE;
        }

        if (
            array_key_exists($holder, $this->typeDefinitions[$originClass]['parents'] ?? [])
            || array_key_exists($originClass, $this->typeDefinitions[$holder]['parents'] ?? [])
        ) {
            return Visibility::PROTECTED;
        }

        return Visibility::PUBLIC;
    }

    /**
     * The visibility that the member has after all reported changes. It is the declared one when the member gets no report.
     * The floor of a member comes from the new visibility of the same member in the ancestors, so one run is enough.
     *
     * @param MemberDefinition $memberData
     * @return Visibility::*
     */
    private function getNewVisibility(
        string $typeName,
        MemberType $memberType,
        string $memberName,
        array $memberData,
    ): int
    {
        $cacheKey = "{$memberType->value}/{$typeName}::{$memberName}";

        if (isset($this->newVisibility[$cacheKey])) {
            return $this->newVisibility[$cacheKey];
        }

        $declared = $this->getEffectiveVisibility($memberData['visibility']);
        $this->newVisibility[$cacheKey] = $declared; // also the answer for a cycle: a class and its ancestor can use the same trait

        $kind = $this->typeDefinitions[$typeName]['kind'] ?? null;
        $abstract = $memberData['abstract'] ?? false;

        $skipped = match ($memberType) {
            MemberType::METHOD => !$this->detectMethods
                || ($abstract && $kind === ClassLikeKind::TRAIT->value) // only a requirement for the holder, the real method lives elsewhere
                || (str_starts_with($memberName, '__') && !in_array($memberName, ['__construct', '__clone'], true)), // the engine calls magic methods
            MemberType::CONSTANT => !$this->detectConstants,
            MemberType::PROPERTY => !$this->detectProperties
                || ($memberData['asymmetric'] ?? false), // the set visibility limits the change, not supported
        };

        if ($skipped || $kind === ClassLikeKind::INTERFACE->value || $declared === Visibility::PRIVATE) {
            return $declared;
        }

        $memberKeys = match ($memberType) {
            MemberType::METHOD => (new ClassMethodRef($typeName, $memberName, possibleDescendant: false))->toKeys(AccessType::READ),
            MemberType::CONSTANT => (new ClassConstantRef($typeName, $memberName, possibleDescendant: false, isEnumCase: TrinaryLogic::createNo()))->toKeys(AccessType::READ),
            MemberType::PROPERTY => [
                ...(new ClassPropertyRef($typeName, $memberName, possibleDescendant: false))->toKeys(AccessType::READ),
                ...(new ClassPropertyRef($typeName, $memberName, possibleDescendant: false))->toKeys(AccessType::WRITE),
            ],
        };

        $required = null;

        foreach ($memberKeys as $memberKey) {
            if (array_key_exists($memberKey, $this->deadMemberKeys)) {
                return $declared; // reported as dead, no need to tune its visibility
            }

            if (isset($this->widestAccess[$memberKey])) {
                $required = $required === null
                    ? $this->widestAccess[$memberKey]
                    : $this->wider($required, $this->widestAccess[$memberKey]);
            }
        }

        if ($required === null) {
            return $declared; // no known usage, nothing to base the decision on
        }

        if ($abstract) {
            $required = $this->wider($required, Visibility::PROTECTED);
        }

        if (!$this->isStricter($required, $declared)) {
            return $declared;
        }

        $required = $this->wider($required, $this->getHierarchyFloor($typeName, $memberType, $memberName));

        if ($this->isStricter($required, $declared)) {
            $this->newVisibility[$cacheKey] = $required;
        }

        return $this->newVisibility[$cacheKey];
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
            $ancestorVisibility = $this->getDeclaredVisibility($ancestor, $memberType, $memberName, afterChange: true);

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
        bool $afterChange = false,
    ): ?int
    {
        $typeDefinition = $this->typeDefinitions[$typeName] ?? null;

        if ($typeDefinition === null) {
            return $this->getDeclaredVisibilityFromReflection($typeName, $memberType, $memberName);
        }

        $ownMember = $this->findMember($typeName, $memberType, $memberName);

        if ($ownMember !== null) {
            if ($typeDefinition['kind'] === ClassLikeKind::INTERFACE->value) {
                return Visibility::PUBLIC;
            }

            return $afterChange
                ? $this->getNewVisibility($typeName, $memberType, $this->findMemberName($typeName, $memberType, $memberName), $ownMember)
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
                    return $afterChange
                        ? $this->getNewVisibility($traitName, $memberType, $this->findMemberName($traitName, $memberType, $originalName), $traitMember)
                        : $this->getEffectiveVisibility($traitMember['visibility']);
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

    private function findMemberName(
        string $typeName,
        MemberType $memberType,
        string $memberName,
    ): string
    {
        if ($memberType === MemberType::METHOD && !isset($this->typeDefinitions[$typeName]['methods'][$memberName])) {
            foreach (array_keys($this->typeDefinitions[$typeName]['methods'] ?? []) as $name) {
                if (strcasecmp($name, $memberName) === 0) {
                    return $name;
                }
            }
        }

        return $memberName;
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
            foreach ($this->getTraitUsers($traitName) as $user) {
                foreach ($this->typeDefinitions[$user]['traits'][$traitName]['visibilityChanged'] ?? [] as $changedMethod) {
                    if (strcasecmp($changedMethod, $memberName) === 0) {
                        return true; // "foo as protected" in the use statement
                    }
                }
            }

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
     * @param Visibility::* $required
     */
    private function buildError(
        string $typeName,
        MemberType $memberType,
        string $memberName,
        int $required,
        string $file,
        int $line,
    ): IdentifierRuleError
    {
        [$kindName, $memberHuman, $identifier] = match ($memberType) {
            MemberType::METHOD => ['Method', "{$typeName}::{$memberName}()", self::IDENTIFIER_METHOD],
            MemberType::CONSTANT => ['Constant', "{$typeName}::{$memberName}", self::IDENTIFIER_CONSTANT],
            MemberType::PROPERTY => ['Property', "{$typeName}::\${$memberName}", self::IDENTIFIER_PROPERTY],
        };

        $typeKind = $this->typeDefinitions[$typeName]['kind'] ?? null;
        $usedOnlyIn = match (true) {
            $typeKind === ClassLikeKind::TRAIT->value && $required === Visibility::PRIVATE => 'in classes that use the trait',
            $typeKind === ClassLikeKind::TRAIT->value => 'in the hierarchy of classes that use the trait',
            $typeKind === ClassLikeKind::ENUM->value => 'in its enum',
            $required === Visibility::PRIVATE => 'in its class',
            default => 'in its class hierarchy',
        };
        $requiredLabel = $this->getLabel($required);

        return RuleErrorBuilder::message("{$kindName} {$memberHuman} is used only {$usedOnlyIn}, it can be {$requiredLabel}")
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
