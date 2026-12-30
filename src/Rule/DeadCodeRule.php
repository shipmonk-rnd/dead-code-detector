<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Rule;

use LogicException;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Command\Output;
use PHPStan\Diagnose\DiagnoseExtension;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\TrinaryLogic;
use ShipMonk\PHPStan\DeadCode\Cache\UsageCacheStorage;
use ShipMonk\PHPStan\DeadCode\Collector\ClassDefinitionCollector;
use ShipMonk\PHPStan\DeadCode\Collector\ConstantFetchCollector;
use ShipMonk\PHPStan\DeadCode\Collector\MethodCallCollector;
use ShipMonk\PHPStan\DeadCode\Collector\PropertyAccessCollector;
use ShipMonk\PHPStan\DeadCode\Collector\ProvidedUsagesCollector;
use ShipMonk\PHPStan\DeadCode\Compatibility\BackwardCompatibilityChecker;
use ShipMonk\PHPStan\DeadCode\Debug\DebugUsagePrinter;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Enum\ClassLikeKind;
use ShipMonk\PHPStan\DeadCode\Enum\MemberType;
use ShipMonk\PHPStan\DeadCode\Enum\NeverReportedReason;
use ShipMonk\PHPStan\DeadCode\Enum\Visibility;
use ShipMonk\PHPStan\DeadCode\Error\BlackMember;
use ShipMonk\PHPStan\DeadCode\Graph\ClassConstantRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMemberRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMemberUsage;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyRef;
use ShipMonk\PHPStan\DeadCode\Graph\CollectedUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Hierarchy\ClassHierarchy;
use ShipMonk\PHPStan\DeadCode\Visibility\UselessVisibilityAnalyser;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_merge;
use function array_slice;
use function array_unique;
use function array_values;
use function in_array;
use function ksort;
use function sort;
use function str_starts_with;
use function strcasecmp;
use function strtolower;

/**
 * @implements Rule<CollectedDataNode>
 */
final class DeadCodeRule implements Rule, DiagnoseExtension
{

    public const IDENTIFIER_METHOD = 'shipmonk.deadMethod';
    public const IDENTIFIER_CONSTANT = 'shipmonk.deadConstant';
    public const IDENTIFIER_ENUM_CASE = 'shipmonk.deadEnumCase';
    public const IDENTIFIER_PROPERTY_NEVER_READ = 'shipmonk.deadProperty.neverRead';
    public const IDENTIFIER_PROPERTY_NEVER_WRITTEN = 'shipmonk.deadProperty.neverWritten';

    private const UNSUPPORTED_MAGIC_METHODS = [
        '__invoke' => null,
        '__toString' => null,
        '__destruct' => null,
        '__call' => null,
        '__callStatic' => null,
        '__get' => null,
        '__set' => null,
        '__isset' => null,
        '__unset' => null,
        '__sleep' => null,
        '__wakeup' => null,
        '__serialize' => null,
        '__unserialize' => null,
        '__set_state' => null,
        '__debugInfo' => null,
    ];

    private UsageCacheStorage $usageCacheStorage;

    /**
     * typename => data
     *
     * @var array<string, array{
     *      kind: value-of<ClassLikeKind>,
     *      name: string,
     *      file: string,
     *      cases: array<string, array{line: int}>,
     *      constants: array<string, array{line: int, visibility: int-mask-of<Visibility::*>}>,
     *      properties: array<string, array{line: int, default: bool, virtual: bool, setHook: bool, visibility: int-mask-of<Visibility::*>, asymmetric: bool}>,
     *      methods: array<string, array{line: int, params: int, abstract: bool, visibility: int-mask-of<Visibility::*>}>,
     *      parents: array<string, null>,
     *      traits: array<string, array{excluded?: list<string>, aliases?: array<string, string>, visibilityChanged?: list<string>}>,
     *      interfaces: array<string, null>
     * }>
     */
    private array $typeDefinitions = [];

    /**
     * type => [trait user => [trait => [aliased_member_name => original_member_name]]]
     *
     * @var array<value-of<MemberType>, array<string, array<string, array<string, string>>>>
     */
    private array $traitMembers = [];

    /**
     * @var array<string, list<string>>
     */
    private array $memberAlternativesCache = [];

    /**
     * memberKey => DeadMember
     *
     * @var array<string, BlackMember>
     */
    private array $blackMembers = [];

    /**
     * memberType => [normalizedMemberNameOrAny => CollectedUsage[]] where the index is the normalized member name or the ANY_MEMBER sentinel
     *
     * @var array<value-of<MemberType>, array<string, non-empty-list<CollectedUsage>>>
     */
    private array $mixedClassNameUsages = [];

    /**
     * callerKey => array<calleeKey, propagating>
     *
     * @var array<string, array<string, bool>>
     */
    private array $usageGraph = [];

    /**
     * memberKey => the widest access level of all usages (public when a usage comes from an unrelated class)
     *
     * @var array<string, Visibility::*>
     */
    private array $widestAccess = [];

    /**
     * cacheKey => [memberKey => [class that holds the member => true when a descendant of that class can reach the member]]
     *
     * @var array<string, array<string, array<string, bool>>>
     */
    private array $memberHoldersCache = [];

    public function __construct(
        private readonly DebugUsagePrinter $debugUsagePrinter,
        UsageCacheStorage $usageCacheStorage,
        private readonly ClassHierarchy $classHierarchy,
        private readonly UselessVisibilityAnalyser $uselessVisibilityAnalyser,
        private readonly bool $detectDeadMethods,
        private readonly bool $detectDeadConstants,
        private readonly bool $detectDeadEnumCases,
        private readonly bool $detectNeverReadProperties,
        private readonly bool $detectNeverWrittenProperties,
        private readonly bool $reportTransitivelyDeadMethodAsSeparateError,
        BackwardCompatibilityChecker $checker,
    )
    {
        $this->usageCacheStorage = $usageCacheStorage;
        $checker->check();
    }

    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    /**
     * @param CollectedDataNode $node
     * @return list<IdentifierRuleError>
     */
    public function processNode(
        Node $node,
        Scope $scope,
    ): array
    {
        if ($node->isOnlyFilesAnalysis()) {
            return [];
        }

        foreach ($node->iterate(ClassDefinitionCollector::class) as $file => $data) {
            foreach ($data as $typeData) {
                $typeName = $typeData['name'];
                $this->typeDefinitions[$typeName] = [
                    'kind' => $typeData['kind'],
                    'name' => $typeName,
                    'file' => $file,
                    'cases' => $typeData['cases'],
                    'constants' => $typeData['constants'],
                    'properties' => $typeData['properties'],
                    'methods' => $typeData['methods'],
                    'parents' => $typeData['parents'],
                    'traits' => $typeData['traits'],
                    'interfaces' => $typeData['interfaces'],
                ];
            }
        }

        foreach ($this->typeDefinitions as $typeName => $typeDefinition) {
            $methods = $typeDefinition['methods'];
            $constants = $typeDefinition['constants'];
            $cases = $typeDefinition['cases'];
            $properties = $typeDefinition['properties'];
            $file = $typeDefinition['file'];

            $ancestorNames = $this->getAncestorNames($typeName);

            $this->fillTraitMethodUsages($typeName, $this->getTraitUsages($typeName), $this->getTypeMethods($typeName));
            $this->fillTraitConstantUsages($typeName, $this->getTraitUsages($typeName), $this->getTypeConstants($typeName));
            $this->fillTraitPropertyUsages($typeName, $this->getTraitUsages($typeName), $this->getTypeProperties($typeName));
            $this->fillClassHierarchy($typeName, $ancestorNames);

            foreach ($methods as $methodName => $methodData) {
                $methodRef = new ClassMethodRef($typeName, $methodName, possibleDescendant: false);
                $methodKeys = $methodRef->toKeys(AccessType::READ);

                if ($this->detectDeadMethods) {
                    foreach ($methodKeys as $methodKey) {
                        $this->blackMembers[$methodKey] = new BlackMember($methodRef, AccessType::READ, $file, $methodData['line']);
                    }
                }
            }

            foreach ($constants as $constantName => $constantData) {
                $constantRef = new ClassConstantRef($typeName, $constantName, possibleDescendant: false, isEnumCase: TrinaryLogic::createNo());
                $constantKeys = $constantRef->toKeys(AccessType::READ);

                if ($this->detectDeadConstants) {
                    foreach ($constantKeys as $constantKey) {
                        $this->blackMembers[$constantKey] = new BlackMember($constantRef, AccessType::READ, $file, $constantData['line']);
                    }
                }
            }

            foreach ($cases as $enumCaseName => $enumCaseData) {
                $enumCaseRef = new ClassConstantRef($typeName, $enumCaseName, possibleDescendant: false, isEnumCase: TrinaryLogic::createYes());
                $enumCaseKeys = $enumCaseRef->toKeys(AccessType::READ);

                if ($this->detectDeadEnumCases) {
                    foreach ($enumCaseKeys as $enumCaseKey) {
                        $this->blackMembers[$enumCaseKey] = new BlackMember($enumCaseRef, AccessType::READ, $file, $enumCaseData['line']);
                    }
                }
            }

            foreach ($properties as $propertyName => $propertyData) {
                $accessTypes = [];
                if ($this->detectNeverReadProperties) {
                    $accessTypes[] = AccessType::READ;
                }
                if (
                    $this->detectNeverWrittenProperties
                    && !$propertyData['default'] // consider properties with default values as written
                    && !($propertyData['virtual'] && !$propertyData['setHook']) // virtual properties without set hook cannot be written to
                ) {
                    $accessTypes[] = AccessType::WRITE;
                }
                foreach ($accessTypes as $accessType) {
                    $propertyRef = new ClassPropertyRef($typeName, $propertyName, possibleDescendant: false);
                    $propertyKeys = $propertyRef->toKeys($accessType);

                    foreach ($propertyKeys as $propertyKey) {
                        $this->blackMembers[$propertyKey] = new BlackMember($propertyRef, $accessType, $file, $propertyData['line']);
                    }
                }
            }
        }

        $this->debugUsagePrinter->markAnalysedMembers($this->blackMembers);

        $errors = $this->processKnownCollectedUsages($this->getKnownCollectedUsages($node));

        // free memory, this data can be huge and are no longer needed
        $this->traitMembers = [];
        $this->memberAlternativesCache = [];
        $this->blackMembers = [];
        $this->usageGraph = [];
        $this->widestAccess = [];
        $this->memberHoldersCache = [];

        return $errors;
    }

    /**
     * Yields each usage right after unpack, so that the rule does not hold all usages at the same time.
     *
     * @return iterable<CollectedUsage>
     */
    private function getKnownCollectedUsages(CollectedDataNode $node): iterable
    {
        $usageCollectors = [
            MethodCallCollector::class,
            ProvidedUsagesCollector::class,
            ConstantFetchCollector::class,
            PropertyAccessCollector::class,
        ];

        foreach ($usageCollectors as $usageCollector) {
            foreach ($node->iterate($usageCollector) as $file => $usesPerFile) {
                foreach ($usesPerFile as $hashes) {
                    foreach ($hashes as $hash) {
                        foreach ($this->usageCacheStorage->unpack($hash, $file) as $collectedUsage) {
                            $memberUsage = $collectedUsage->getUsage();
                            $className = $memberUsage->getMemberRef()->getClassName();

                            if ($className === null) {
                                $memberName = $memberUsage->getMemberRef()->getMemberName();
                                $memberType = $memberUsage->getMemberType()->value;
                                $normalizedMemberNameOrAny = $memberName === null
                                    ? DebugUsagePrinter::ANY_MEMBER
                                    : $this->getNormalizedMemberName($memberType, $memberName);
                                $this->mixedClassNameUsages[$memberType][$normalizedMemberNameOrAny][] = $collectedUsage;
                                continue;
                            }

                            yield $collectedUsage;
                        }
                    }
                }
            }
        }

        $this->usageCacheStorage->gc();

        foreach ($this->typeDefinitions as $typeName => $typeDef) {
            $memberNamesForMixedExpand = [
                MemberType::METHOD->value => array_keys($typeDef['methods']),
                MemberType::CONSTANT->value => array_merge(
                    array_keys($typeDef['constants']),
                    array_keys($typeDef['cases']),
                ),
                MemberType::PROPERTY->value => array_keys($typeDef['properties']),
            ];

            foreach ($memberNamesForMixedExpand as $memberType => $memberNames) {
                foreach ($memberNames as $memberName) {
                    $normalizedMemberName = $this->getNormalizedMemberName($memberType, $memberName);

                    foreach ($this->mixedClassNameUsages[$memberType][$normalizedMemberName] ?? [] as $mixedUsage) {
                        yield $mixedUsage->concretizeMixedClassNameUsage($typeName);
                    }
                }
            }
        }
    }

    /**
     * @param iterable<CollectedUsage> $knownCollectedUsages
     * @return list<IdentifierRuleError>
     */
    private function processKnownCollectedUsages(iterable $knownCollectedUsages): array
    {
        /** @var array<string, true> $whiteMembers */
        $whiteMembers = [];
        /** @var list<CollectedUsage> $excludedMemberUsages */
        $excludedMemberUsages = [];
        $previousOrigin = null;
        $alternativeOriginKeys = [];
        $trackAccess = $this->uselessVisibilityAnalyser->isEnabled();

        foreach ($knownCollectedUsages as $collectedUsage) {
            if ($trackAccess) {
                $this->recordAccess($collectedUsage); // also for excluded usages, those still need the visibility
            }

            if ($collectedUsage->isExcluded()) {
                $excludedMemberUsages[] = $collectedUsage;
                continue;
            }

            $memberUsage = $collectedUsage->getUsage();
            $accessType = $memberUsage->getAccessType();
            $origin = $memberUsage->getOrigin();
            $isWhite = $this->isConsideredWhite($memberUsage);
            $isPropagating = $memberUsage->isPropagating();

            $alternativeMemberKeys = $this->getAlternativeMemberKeys($memberUsage->getMemberRef(), $accessType);

            // usages arrive grouped by their origin, so the keys of the previous origin usually apply
            if ($previousOrigin === null || !$this->isSameOriginMember($origin, $previousOrigin)) {
                $alternativeOriginKeys = $origin->hasClassMemberRef()
                    ? $this->getAlternativeMemberKeys($origin->toClassMemberRef(), $origin->getAccessType())
                    : [];
                $previousOrigin = $origin;
            }

            foreach ($alternativeMemberKeys as $alternativeMemberKey) {
                foreach ($alternativeOriginKeys as $alternativeOriginKey) {
                    $edgePropagates = $this->usageGraph[$alternativeOriginKey][$alternativeMemberKey] ?? null;

                    if ($edgePropagates === null || (!$edgePropagates && $isPropagating)) {
                        $this->usageGraph[$alternativeOriginKey][$alternativeMemberKey] = $isPropagating;
                        $this->debugUsagePrinter->recordEdgeUsage($alternativeOriginKey, $alternativeMemberKey, $memberUsage);
                    }
                }

                if ($isWhite) {
                    $whiteMembers[$alternativeMemberKey] = true;
                    $this->debugUsagePrinter->recordEntryUsage($alternativeMemberKey, $memberUsage);
                }
            }

            $this->debugUsagePrinter->recordUsage($collectedUsage, $alternativeMemberKeys);
        }

        $visited = [];
        $callers = [];
        foreach (array_keys($whiteMembers) as $whiteCalleeKey) {
            $callers[$whiteCalleeKey] = null;
            $this->markReachableAsWhite($whiteCalleeKey, $visited, $callers, true);
        }
        unset($visited, $callers);

        foreach ($this->blackMembers as $blackMemberKey => $blackMember) {
            $neverReportedReason = $this->isNeverReportedAsDead($blackMember);

            if ($neverReportedReason !== null) {
                $this->debugUsagePrinter->markMemberAsNeverReported($blackMember, $neverReportedReason->value);

                unset($this->blackMembers[$blackMemberKey]);
            }
        }

        foreach ($excludedMemberUsages as $excludedMemberUsage) {
            $excludedMemberRef = $excludedMemberUsage->getUsage()->getMemberRef();
            $accessType = $excludedMemberUsage->getUsage()->getAccessType();
            $alternativeExcludedMemberKeys = $this->getAlternativeMemberKeys($excludedMemberRef, $accessType);

            foreach ($alternativeExcludedMemberKeys as $alternativeExcludedMemberKey) {
                if (!isset($this->blackMembers[$alternativeExcludedMemberKey])) {
                    continue;
                }

                $this->blackMembers[$alternativeExcludedMemberKey]->addExcludedUsage($excludedMemberUsage);
            }

            $this->debugUsagePrinter->recordUsage($excludedMemberUsage, $alternativeExcludedMemberKeys);
        }

        if ($this->reportTransitivelyDeadMethodAsSeparateError) {
            $errorGroups = array_map(static fn (BlackMember $member): array => [$member], $this->blackMembers);
        } else {
            $errorGroups = $this->groupDeadMembers();
        }

        $errors = [];

        foreach ($errorGroups as $deadGroup) {
            $errors[] = $this->buildError($deadGroup);
        }

        if ($trackAccess) {
            $errors = [
                ...$errors,
                ...$this->uselessVisibilityAnalyser->analyse($this->typeDefinitions, $this->traitMembers, $this->widestAccess, $this->blackMembers),
            ];
        }

        return $errors;
    }

    private function recordAccess(CollectedUsage $collectedUsage): void
    {
        $memberUsage = $collectedUsage->getUsage();
        $minimalVisibility = $collectedUsage->getMinimalVisibility();
        $originClass = $memberUsage->getOrigin()->getClassName();

        foreach ($this->getMemberHolders($memberUsage->getMemberRef(), $memberUsage->getAccessType()) as $memberKey => $holders) {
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
     * The visibility that the member needs, so that code in the origin class can access it in the holder class.
     *
     * @return Visibility::*
     */
    private function getAccessLevel(
        ?string $originClass,
        string $holder,
    ): int
    {
        if ($originClass === null || $this->isAnonymousClass($originClass)) {
            return Visibility::PUBLIC;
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
     * Like getAlternativeMemberKeys(), but keeps the class where the lookup found each member.
     * That class differs from the declaring one for trait members: it is the class that uses the trait.
     *
     * @param ClassMemberRef<?string, ?string> $member
     * @return array<string, array<string, bool>> memberKey => [holder => true when a descendant of the holder can reach the member]
     */
    private function getMemberHolders(
        ClassMemberRef $member,
        AccessType $accessType,
    ): array
    {
        if (!$member->hasKnownClass()) {
            throw new LogicException('Those were eliminated above, should never happen');
        }

        $cacheKey = $this->buildCacheKey($member, $accessType);

        if (isset($this->memberHoldersCache[$cacheKey])) {
            return $this->memberHoldersCache[$cacheKey];
        }

        $classNames = [
            $member->getClassName(),
            ...($member->isPossibleDescendant() ? $this->classHierarchy->getClassDescendants($member->getClassName()) : []),
        ];
        $memberName = $member->getMemberName();

        $result = [];

        foreach ($classNames as $className) {
            $foundMemberNames = [];

            foreach ([$className, ...$this->getAncestorNames($className)] as $holder) {
                if ($memberName !== null) {
                    $definerKeys = $this->findDefinerKeys($member->withKnownNames($holder, $memberName), $accessType, includeParentLookup: false);

                    foreach ($definerKeys as $definerKey) {
                        $result[$definerKey][$holder] = ($result[$definerKey][$holder] ?? false) || $holder !== $className;
                    }

                    if ($definerKeys !== []) {
                        break; // the first definer takes the usage
                    }
                } else {
                    foreach ($this->getPossibleDefinerKeys($member->withKnownClass($holder), $accessType, includeParentLookup: false, foundMemberNames: $foundMemberNames) as $definerKey) {
                        $result[$definerKey][$holder] = ($result[$definerKey][$holder] ?? false) || $holder !== $className;
                    }
                }
            }
        }

        $this->memberHoldersCache[$cacheKey] = $result;

        return $result;
    }

    /**
     * @param array<string, array{excluded?: list<string>, aliases?: array<string, string>, visibilityChanged?: list<string>}> $usedTraits
     * @param list<string> $overriddenMethods
     */
    private function fillTraitMethodUsages(
        string $typeName,
        array $usedTraits,
        array $overriddenMethods,
    ): void
    {
        foreach ($usedTraits as $traitName => $adaptations) {
            $traitMethods = $this->typeDefinitions[$traitName]['methods'] ?? [];

            // method names are case-insensitive in PHP, but adaptations are stored as written
            $excludedMethods = array_map(
                static fn (string $excludedMethod): string => strtolower($excludedMethod),
                array_merge(
                    $overriddenMethods,
                    $adaptations['excluded'] ?? [],
                ),
            );

            $aliases = [];

            foreach ($adaptations['aliases'] ?? [] as $sourceMethodName => $newMethodName) {
                $aliases[strtolower($sourceMethodName)] = $newMethodName;
            }

            foreach ($traitMethods as $traitMethod => $traitMethodData) {
                if ($traitMethodData['abstract']) {
                    continue; // abstract trait methods are ignored, should correlate with isNeverReportedAsDead
                }

                $aliasMethodName = $aliases[strtolower($traitMethod)] ?? null;

                // both method names need to work
                if ($aliasMethodName !== null) {
                    $this->traitMembers[MemberType::METHOD->value][$typeName][$traitName][$aliasMethodName] = $traitMethod;
                }

                if (in_array(strtolower($traitMethod), $excludedMethods, true)) {
                    continue; // was replaced by insteadof
                }

                $overriddenMethods[] = $traitMethod;
                $this->traitMembers[MemberType::METHOD->value][$typeName][$traitName][$traitMethod] = $traitMethod;
            }

            $this->fillTraitMethodUsages($typeName, $this->getTraitUsages($traitName), $overriddenMethods);
        }
    }

    /**
     * @param array<string, array{excluded?: list<string>, aliases?: array<string, string>, visibilityChanged?: list<string>}> $usedTraits
     * @param list<string> $overriddenConstants
     */
    private function fillTraitConstantUsages(
        string $typeName,
        array $usedTraits,
        array $overriddenConstants,
    ): void
    {
        foreach ($usedTraits as $traitName => $traitInfo) {
            $traitConstants = $this->typeDefinitions[$traitName]['constants'] ?? [];

            $excludedConstants = $overriddenConstants;

            foreach ($traitConstants as $traitConstant => $constantInfo) {
                if (in_array($traitConstant, $excludedConstants, true)) {
                    continue;
                }

                $overriddenConstants[] = $traitConstant;
                $this->traitMembers[MemberType::CONSTANT->value][$typeName][$traitName][$traitConstant] = $traitConstant;
            }

            $this->fillTraitConstantUsages($typeName, $this->getTraitUsages($traitName), $overriddenConstants);
        }
    }

    /**
     * @param array<string, array{excluded?: list<string>, aliases?: array<string, string>, visibilityChanged?: list<string>}> $usedTraits
     * @param list<string> $overriddenProperties
     */
    private function fillTraitPropertyUsages(
        string $typeName,
        array $usedTraits,
        array $overriddenProperties,
    ): void
    {
        foreach ($usedTraits as $traitName => $traitInfo) {
            $traitProperties = $this->typeDefinitions[$traitName]['properties'] ?? [];

            $excludedProperties = $overriddenProperties;

            foreach ($traitProperties as $traitConstant => $constantInfo) {
                if (in_array($traitConstant, $excludedProperties, true)) {
                    continue;
                }

                $overriddenProperties[] = $traitConstant;
                $this->traitMembers[MemberType::PROPERTY->value][$typeName][$traitName][$traitConstant] = $traitConstant;
            }

            $this->fillTraitPropertyUsages($typeName, $this->getTraitUsages($traitName), $overriddenProperties);
        }
    }

    /**
     * @param list<string> $ancestorNames
     */
    private function fillClassHierarchy(
        string $typeName,
        array $ancestorNames,
    ): void
    {
        foreach ($ancestorNames as $ancestorName) {
            $this->classHierarchy->registerClassPair($ancestorName, $typeName);
        }
    }

    private function isAnonymousClass(?string $className): bool
    {
        // https://github.com/phpstan/phpstan/issues/8410 workaround, ideally this should not be ignored
        return $className !== null && str_starts_with($className, 'AnonymousClass');
    }

    /**
     * @param ClassMemberRef<?string, ?string> $member
     * @return list<string>
     */
    private function getAlternativeMemberKeys(
        ClassMemberRef $member,
        AccessType $accessType,
    ): array
    {
        if (!$member->hasKnownClass()) {
            throw new LogicException('Those were eliminated above, should never happen');
        }

        $cacheKey = $this->buildCacheKey($member, $accessType);

        if (isset($this->memberAlternativesCache[$cacheKey])) {
            return $this->memberAlternativesCache[$cacheKey];
        }

        $descendantsToCheck = $member->isPossibleDescendant() ? $this->classHierarchy->getClassDescendants($member->getClassName()) : [];
        $meAndDescendants = [
            $member->getClassName(),
            ...$descendantsToCheck,
        ];

        $result = [];

        foreach ($meAndDescendants as $className) {
            if ($member->getMemberName() !== null) {
                foreach ($this->findDefinerKeys($member->withKnownNames($className, $member->getMemberName()), $accessType) as $definerKey) {
                    $result[] = $definerKey;
                }

            } else {
                foreach ($this->getPossibleDefinerKeys($member->withKnownClass($className), $accessType) as $possibleDefinerKey) {
                    $result[] = $possibleDefinerKey;
                }
            }
        }

        $result = array_values(array_unique($result));

        $this->memberAlternativesCache[$cacheKey] = $result;

        return $result;
    }

    private function isSameOriginMember(
        UsageOrigin $origin,
        UsageOrigin $otherOrigin,
    ): bool
    {
        return $origin->getMemberName() === $otherOrigin->getMemberName()
            && $origin->getClassName() === $otherOrigin->getClassName()
            && $origin->getMemberType() === $otherOrigin->getMemberType()
            && $origin->getAccessType() === $otherOrigin->getAccessType();
    }

    /**
     * @param ClassMemberRef<?string, ?string> $member
     */
    private function buildCacheKey(
        ClassMemberRef $member,
        AccessType $accessType,
    ): string
    {
        $enumCase = $member instanceof ClassConstantRef ? $member->isEnumCase()->describe() : '';
        $descendant = $member->isPossibleDescendant() ? 'd' : '';

        return "{$member->getMemberType()->value}/{$accessType->value}/{$enumCase}/{$descendant}/{$member->toHumanString()}";
    }

    /**
     * @param ClassMemberRef<string, string> $memberRef
     * @return list<string>
     */
    private function findDefinerKeys(
        ClassMemberRef $memberRef,
        AccessType $accessType,
        bool $includeParentLookup = true,
    ): array
    {
        $definedMemberName = $this->findDefinedMemberName($memberRef);

        if ($definedMemberName !== null) {
            // use the declared-case name so the usage matches the definition even when called with a different case
            return $memberRef->withKnownMember($definedMemberName)->toKeys($accessType);
        }

        // search for definition in traits
        $traitMethodKeys = $this->getDeclaringTraitKeys($memberRef, $accessType);

        if ($traitMethodKeys !== []) {
            return $traitMethodKeys;
        }

        if ($includeParentLookup) {
            $parentNames = $this->getAncestorNames($memberRef->getClassName());

            // search for definition in parents (and its traits)
            foreach ($parentNames as $parentName) {
                $found = $this->findDefinerKeys($memberRef->withKnownClass($parentName), $accessType, includeParentLookup: false);

                if ($found !== []) {
                    return $found;
                }
            }
        }

        return [];
    }

    /**
     * @param ClassMemberRef<string, ?string> $memberRef
     * @param array<string, true> $foundMemberNames Reference needed to ensure first parent takes the usage
     * @return list<string>
     */
    private function getPossibleDefinerKeys(
        ClassMemberRef $memberRef,
        AccessType $accessType,
        bool $includeParentLookup = true,
        array &$foundMemberNames = [],
    ): array
    {
        /** @var list<string> $result */
        $result = [];
        $className = $memberRef->getClassName();
        $memberType = $memberRef->getMemberType();

        foreach ($this->getMemberNames($memberRef) as $memberName) {
            $memberKeys = $memberRef->withKnownMember($memberName)->toKeys($accessType);

            if (isset($foundMemberNames[$memberName])) {
                continue;
            }

            foreach ($memberKeys as $memberKey) {
                $result[] = $memberKey;
            }
            $foundMemberNames[$memberName] = true;
        }

        // search for definition in traits
        foreach ($this->traitMembers[$memberType->value][$className] ?? [] as $traitName => $traitMemberNames) {
            foreach ($traitMemberNames as $aliasedMemberName => $traitMemberName) {
                if (isset($foundMemberNames[$aliasedMemberName])) {
                    continue;
                }

                $traitKeys = $memberRef->withKnownNames($traitName, $traitMemberName)->toKeys($accessType);
                foreach ($traitKeys as $traitKey) {
                    $result[] = $traitKey;
                }
                $foundMemberNames[$aliasedMemberName] = true;
            }
        }

        if ($includeParentLookup) {
            $parentNames = $this->getAncestorNames($className);

            // search for definition in parents (and its traits)
            foreach ($parentNames as $parentName) {
                $result = [
                    ...$result,
                    ...$this->getPossibleDefinerKeys($memberRef->withKnownClass($parentName), $accessType, false, $foundMemberNames),
                ];
            }
        }

        return $result;
    }

    /**
     * @param ClassMemberRef<string, string> $memberRef
     * @return list<string>
     */
    private function getDeclaringTraitKeys(
        ClassMemberRef $memberRef,
        AccessType $accessType,
    ): array
    {
        $memberType = $memberRef->getMemberType();
        $className = $memberRef->getClassName();
        $memberName = $memberRef->getMemberName();
        $caseInsensitive = $memberRef instanceof ClassMethodRef; // method names are case-insensitive in PHP

        foreach ($this->traitMembers[$memberType->value][$className] ?? [] as $traitName => $traitMemberNames) {
            foreach ($traitMemberNames as $aliasedMemberName => $traitMemberName) {
                if (
                    $memberName === $aliasedMemberName
                    || ($caseInsensitive && strcasecmp($aliasedMemberName, $memberName) === 0)
                ) {
                    return $memberRef->withKnownNames($traitName, $traitMemberName)->toKeys($accessType);
                }
            }
        }

        return [];
    }

    /**
     * @param array<string, bool> $visited memberKey => visited with transitive walk
     * @param array<string, string|null> $callers memberKey => the member that the walk came from, null for an entry point
     */
    private function markReachableAsWhite(
        string $callerKey,
        array &$visited,
        array &$callers,
        bool $transitiveWalk,
    ): void
    {
        $callees = $this->usageGraph[$callerKey] ?? [];

        if (isset($this->blackMembers[$callerKey])) {
            $this->debugUsagePrinter->markMemberAsWhite($this->blackMembers[$callerKey], $callerKey, $callers);

            unset($this->blackMembers[$callerKey]);
        }

        $visited[$callerKey] = $transitiveWalk;

        if (!$transitiveWalk) {
            return;
        }

        foreach ($callees as $calleeKey => $shouldPropagate) {
            $visitedWithPropagation = $visited[$calleeKey] ?? null; // null = not visited yet

            $revisitAddsNothing = match ($visitedWithPropagation) {
                null => false, // never visited: always enter
                false => !$shouldPropagate, // visited weakly: only an upgrade adds something
                true => true, // visited strongly: nothing left to mark
            };

            if ($revisitAddsNothing) {
                continue;
            }

            $callers[$calleeKey] = $callerKey;
            $this->markReachableAsWhite($calleeKey, $visited, $callers, $shouldPropagate);
        }
    }

    /**
     * @param array<string, null> $visitedKeys
     * @return list<string>
     */
    private function getTransitiveDeadCalls(
        string $callerKey,
        array $visitedKeys = [],
    ): array
    {
        $visitedKeys = $visitedKeys === [] ? [$callerKey => null] : $visitedKeys;
        $callees = $this->usageGraph[$callerKey] ?? [];

        $result = [];

        foreach ($callees as $calleeKey => $propagates) {
            if (array_key_exists($calleeKey, $visitedKeys)) {
                continue;
            }

            if (!isset($this->blackMembers[$calleeKey])) {
                continue;
            }

            if (!$propagates) {
                continue;
            }

            $result[] = $calleeKey;
            $visitedKeys[$calleeKey] = null;

            foreach ($this->getTransitiveDeadCalls($calleeKey, $visitedKeys) as $transitiveDead) {
                $result[] = $transitiveDead;
                $visitedKeys[$transitiveDead] = null;
            }
        }

        return $result;
    }

    /**
     * @return list<non-empty-list<BlackMember>>
     */
    private function groupDeadMembers(): array
    {
        ksort($this->blackMembers);

        $deadGroups = [];

        /** @var array<string, true> $deadMethodsWithCaller */
        $deadMethodsWithCaller = [];

        foreach ($this->usageGraph as $caller => $callees) {
            if (!array_key_exists($caller, $this->blackMembers)) {
                continue;
            }

            foreach ($callees as $callee => $propagates) {
                if (array_key_exists($callee, $this->blackMembers) && $propagates) {
                    $deadMethodsWithCaller[$callee] = true;
                }
            }
        }

        $methodsGrouped = [];

        foreach ($this->blackMembers as $deadMemberKey => $blackMember) {
            if (isset($methodsGrouped[$deadMemberKey])) {
                continue;
            }

            if (isset($deadMethodsWithCaller[$deadMemberKey])) {
                continue; // has a caller, thus should be part of a group, not a group representative
            }

            $deadGroups[$deadMemberKey][$deadMemberKey] = $blackMember;
            $methodsGrouped[$deadMemberKey] = true;

            $transitiveMethodKeys = $this->getTransitiveDeadCalls($deadMemberKey);

            foreach ($transitiveMethodKeys as $transitiveMethodKey) {
                $deadGroups[$deadMemberKey][$transitiveMethodKey] = $this->blackMembers[$transitiveMethodKey]; // @phpstan-ignore offsetAccess.notFound
                $methodsGrouped[$transitiveMethodKey] = true;
            }
        }

        // now only cycles remain, lets pick group representatives based on first occurrence
        foreach ($this->blackMembers as $deadMemberKey => $blackMember) {
            if (isset($methodsGrouped[$deadMemberKey])) {
                continue;
            }

            $transitiveDeadMethods = $this->getTransitiveDeadCalls($deadMemberKey);

            $deadGroups[$deadMemberKey][$deadMemberKey] = $blackMember;
            $methodsGrouped[$deadMemberKey] = true;

            foreach ($transitiveDeadMethods as $transitiveDeadMethodKey) {
                $deadGroups[$deadMemberKey][$transitiveDeadMethodKey] = $this->blackMembers[$transitiveDeadMethodKey]; // @phpstan-ignore offsetAccess.notFound
                $methodsGrouped[$transitiveDeadMethodKey] = true;
            }
        }

        return array_map('array_values', array_values($deadGroups));
    }

    /**
     * @param non-empty-list<BlackMember> $blackMembersGroup
     */
    private function buildError(array $blackMembersGroup): IdentifierRuleError
    {
        $representative = $blackMembersGroup[0];

        $exclusionMessage = $representative->getExclusionMessage();
        $excludedUsages = $representative->getExcludedUsages();

        $mainErrorMessage = $this->buildMainErrorMessages($representative);

        $builder = RuleErrorBuilder::message("{$mainErrorMessage}{$exclusionMessage}")
            ->file($representative->getFile())
            ->line($representative->getLine())
            ->identifier($representative->getErrorIdentifier());

        $metadata = [];
        $metadata[] = [
            'blackMember' => $representative,
            'transitive' => false,
            'excludedUsages' => $excludedUsages,
        ];

        $tips = [];

        foreach (array_slice($blackMembersGroup, 1) as $transitivelyDeadMember) {
            $exclusionMessage = $transitivelyDeadMember->getExclusionMessage();
            $excludedUsages = $transitivelyDeadMember->getExcludedUsages();

            $tips[] = $this->buildTransitiveErrorMessages($transitivelyDeadMember) . $exclusionMessage;
            $metadata[] = [
                'blackMember' => $transitivelyDeadMember,
                'transitive' => true,
                'excludedUsages' => $excludedUsages,
            ];
        }

        $builder->metadata($metadata);

        sort($tips);

        foreach ($tips as $tip) {
            $builder->addTip($tip);
        }

        return $builder->build();
    }

    private function buildMainErrorMessages(BlackMember $blackMember): string
    {
        $memberHumanString = $blackMember->getMember()->toHumanString();

        if ($blackMember->getMember()->getMemberType() === MemberType::PROPERTY) {
            if ($blackMember->getAccessType() === AccessType::READ) {
                return "Property {$memberHumanString} is never read";
            } else {
                return "Property {$memberHumanString} is never written";
            }
        } else {
            return "Unused {$memberHumanString}";
        }
    }

    private function buildTransitiveErrorMessages(BlackMember $blackMember): string
    {
        $memberHumanString = $blackMember->getMember()->toHumanString();

        if ($blackMember->getMember()->getMemberType() === MemberType::PROPERTY) {
            if ($blackMember->getAccessType() === AccessType::READ) {
                return "Thus {$memberHumanString} is transitively never read";
            } else {
                return "Thus {$memberHumanString} is transitively never written";
            }
        } else {
            return "Thus {$memberHumanString} is transitively unused";
        }
    }

    /**
     * @return list<string>
     */
    private function getAncestorNames(string $typeName): array
    {
        return array_merge(
            array_keys($this->typeDefinitions[$typeName]['parents'] ?? []),
            array_keys($this->typeDefinitions[$typeName]['interfaces'] ?? []),
        );
    }

    /**
     * @return list<string>
     */
    private function getTypeMethods(string $typeName): array
    {
        return array_keys($this->typeDefinitions[$typeName]['methods'] ?? []);
    }

    /**
     * @return list<string>
     */
    private function getTypeConstants(string $typeName): array
    {
        return array_keys($this->typeDefinitions[$typeName]['constants'] ?? []);
    }

    /**
     * @return list<string>
     */
    private function getTypeProperties(string $typeName): array
    {
        return array_keys($this->typeDefinitions[$typeName]['properties'] ?? []);
    }

    /**
     * Returns the name of the member as actually declared on the class, or null if it does not exist there.
     * Method lookups are case-insensitive (PHP method names are), so the returned name may differ in case
     * from the one in $memberRef - that declared-case name is then used for graph matching and reporting.
     *
     * @param ClassMemberRef<string, string> $memberRef
     */
    private function findDefinedMemberName(
        ClassMemberRef $memberRef,
    ): ?string
    {
        $typeName = $memberRef->getClassName();
        $memberName = $memberRef->getMemberName();
        $caseInsensitive = $memberRef instanceof ClassMethodRef; // method names are case-insensitive in PHP

        $keys = $this->getTypeDefinitionKeysForMemberType($memberRef);

        foreach ($keys as $key) {
            $definedMembers = $this->typeDefinitions[$typeName][$key] ?? [];

            if (array_key_exists($memberName, $definedMembers)) {
                return $memberName;
            }

            if ($caseInsensitive) {
                foreach (array_keys($definedMembers) as $definedName) {
                    if (strcasecmp($definedName, $memberName) === 0) {
                        return $definedName;
                    }
                }
            }
        }
        return null;
    }

    /**
     * @param ClassMemberRef<string, ?string> $memberRef
     * @return list<string>
     */
    private function getMemberNames(
        ClassMemberRef $memberRef,
    ): array
    {
        $typeName = $memberRef->getClassName();
        $keys = $this->getTypeDefinitionKeysForMemberType($memberRef);

        $result = [];
        foreach ($keys as $key) {
            $result = [
                ...$result,
                ...array_keys($this->typeDefinitions[$typeName][$key] ?? []),
            ];

        }

        return array_values(array_unique($result));
    }

    /**
     * @param ClassMemberRef<string, ?string> $memberRef
     * @return list<'methods'|'constants'|'cases'|'properties'>
     */
    private function getTypeDefinitionKeysForMemberType(ClassMemberRef $memberRef): array
    {
        if ($memberRef instanceof ClassMethodRef) {
            return ['methods'];
        } elseif ($memberRef instanceof ClassConstantRef) {
            if ($memberRef->isEnumCase()->yes()) {
                return ['cases'];
            } elseif ($memberRef->isEnumCase()->no()) {
                return ['constants'];
            } else {
                return ['constants', 'cases'];
            }
        } elseif ($memberRef instanceof ClassPropertyRef) {
            return ['properties'];
        }

        throw new LogicException('Invalid member type');
    }

    /**
     * Member name used to bucket usages with unknown class name. Method names are normalized to lowercase
     * since they are case-insensitive in PHP; other member types stay case-sensitive.
     *
     * @param value-of<MemberType> $memberType
     */
    private function getNormalizedMemberName(
        int $memberType,
        string $memberName,
    ): string
    {
        return $memberType === MemberType::METHOD->value ? strtolower($memberName) : $memberName;
    }

    /**
     * @return array<string, array{excluded?: list<string>, aliases?: array<string, string>, visibilityChanged?: list<string>}>
     */
    private function getTraitUsages(string $typeName): array
    {
        return $this->typeDefinitions[$typeName]['traits'] ?? [];
    }

    private function isConsideredWhite(ClassMemberUsage $memberUsage): bool
    {
        $origin = $memberUsage->getOrigin();
        $originClassName = $origin->getClassName();

        return $originClassName === null // out-of-class scope
            || $this->isAnonymousClass($originClassName)
            || (array_key_exists((string) $origin->getMemberName(), self::UNSUPPORTED_MAGIC_METHODS));
    }

    private function isNeverReportedAsDead(BlackMember $blackMember): ?NeverReportedReason
    {
        if (!$blackMember->getMember() instanceof ClassMethodRef) {
            return null;
        }

        $typeName = $blackMember->getMember()->getClassName();
        $memberName = $blackMember->getMember()->getMemberName();

        $kind = $this->typeDefinitions[$typeName]['kind'] ?? null;
        $params = $this->typeDefinitions[$typeName]['methods'][$memberName]['params'] ?? 0;
        $abstract = $this->typeDefinitions[$typeName]['methods'][$memberName]['abstract'] ?? false;
        $visibility = $this->typeDefinitions[$typeName]['methods'][$memberName]['visibility'] ?? 0;

        if ($kind === ClassLikeKind::TRAIT->value && $abstract) {
            // abstract methods in traits make sense (not dead) only when called within the trait itself, but that is hard to detect for now, so lets ignore them completely
            // the difference from interface methods (or abstract methods) is that those methods can be called over the interface, but you cannot call method over trait
            return NeverReportedReason::ABSTRACT_TRAIT_METHOD;
        }

        if ($memberName === '__construct' && ($visibility & Visibility::PRIVATE) !== 0 && $params === 0) {
            // private constructors with zero parameters are often used to deny instantiation
            return NeverReportedReason::PRIVATE_CONSTRUCTOR_NO_PARAMS;
        }

        if (array_key_exists($memberName, self::UNSUPPORTED_MAGIC_METHODS)) {
            return NeverReportedReason::UNSUPPORTED_MAGIC_METHOD;
        }

        return null;
    }

    public function print(Output $output): void
    {
        $this->debugUsagePrinter->printMixedMemberUsages($output, $this->mixedClassNameUsages);
        $this->debugUsagePrinter->printDebugMemberUsages($output, $this->typeDefinitions);
    }

}
