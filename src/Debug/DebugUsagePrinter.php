<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Debug;

use Composer\InstalledVersions;
use LogicException;
use PHPStan\Command\Output;
use PHPStan\DependencyInjection\Container;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\TrinaryLogic;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Enum\MemberType;
use ShipMonk\PHPStan\DeadCode\Enum\NeverReportedReason;
use ShipMonk\PHPStan\DeadCode\Error\BlackClass;
use ShipMonk\PHPStan\DeadCode\Error\BlackMember;
use ShipMonk\PHPStan\DeadCode\Graph\ClassConstantRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMemberUsage;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassUsage;
use ShipMonk\PHPStan\DeadCode\Graph\CollectedClassUsage;
use ShipMonk\PHPStan\DeadCode\Graph\CollectedUsage;
use ShipMonk\PHPStan\DeadCode\Output\OutputEnhancer;
use ShipMonk\PHPStan\DeadCode\Output\TextUtils;
use ShipMonk\PHPStan\DeadCode\Reflection\ReflectionHelper;
use ShipMonk\PHPStan\DeadCode\Rule\DeadCodeRule;
use function array_map;
use function array_reverse;
use function array_sum;
use function count;
use function explode;
use function implode;
use function ltrim;
use function next;
use function sprintf;
use function str_contains;
use function str_repeat;

final class DebugUsagePrinter
{

    public const ANY_MEMBER = "\0";

    private const CLASS_USAGE_WORD = 'references';

    private readonly OutputEnhancer $outputEnhancer;

    private readonly ReflectionProvider $reflectionProvider;

    private readonly bool $bladeDedupActive;

    /**
     * memberKey => usage info
     *
     * @var array<string, array{typename: string, usageWord: string, analysed?: bool, usages?: list<CollectedUsage|CollectedClassUsage>, eliminationPath?: array<string, ClassMemberUsage|ClassUsage>, neverReported?: value-of<NeverReportedReason>}>
     */
    private array $debugMembers;

    /**
     * callerKey => array<calleeKey, usage>, the one usage that the rule keeps for each edge of its usage graph
     *
     * @var array<string, array<string, ClassMemberUsage|ClassUsage>>
     */
    private array $edgeUsages = [];

    /**
     * memberKey => first usage that makes the member an entry point
     *
     * @var array<string, ClassMemberUsage|ClassUsage>
     */
    private array $entryUsages = [];

    /**
     * False until markAnalysedMembers() runs, which only happens for full (non only-files) analysis.
     */
    private bool $analysed = false;

    /**
     * @param array{enabled: bool|null, deduplicateAcrossViews: bool} $bladeOptions
     */
    public function __construct(
        Container $container,
        OutputEnhancer $outputEnhancer,
        ReflectionProvider $reflectionProvider,
        array $bladeOptions,
    )
    {
        $this->outputEnhancer = $outputEnhancer;
        $this->reflectionProvider = $reflectionProvider;
        $this->debugMembers = $this->buildDebugMemberKeys(
            // @phpstan-ignore offsetAccess.nonOffsetAccessible, offsetAccess.nonOffsetAccessible, missingType.checkedException, argument.type
            $container->getParameter('shipmonkDeadCode')['debug']['usagesOf'], // prevents https://github.com/phpstan/phpstan/issues/12740
        );
        $bladeEnabled = $bladeOptions['enabled'] ?? InstalledVersions::isInstalled('laravel/framework');
        $this->bladeDedupActive = $bladeEnabled && $bladeOptions['deduplicateAcrossViews'];
    }

    /**
     * @param array<value-of<MemberType>, array<string, non-empty-list<CollectedUsage>>> $mixedMemberUsages
     */
    public function printMixedMemberUsages(
        Output $output,
        array $mixedMemberUsages,
    ): void
    {
        if ($mixedMemberUsages === [] || !$output->isDebug()) {
            return;
        }

        $mixedEverythingUsages = [];
        $mixedClassNameUsages = [];

        foreach ($mixedMemberUsages as $memberType => $collectedUsagesByMemberName) {
            foreach ($collectedUsagesByMemberName as $normalizedMemberNameOrAny => $collectedUsages) {
                foreach ($collectedUsages as $collectedUsage) {
                    if ($collectedUsage->isExcluded()) {
                        continue;
                    }

                    if ($normalizedMemberNameOrAny === self::ANY_MEMBER) {
                        $mixedEverythingUsages[$memberType][] = $collectedUsage;
                    } else {
                        $mixedClassNameUsages[$memberType][$normalizedMemberNameOrAny][] = $collectedUsage;
                    }
                }
            }
        }

        $this->printMixedEverythingUsages($output, $mixedEverythingUsages);
        $this->printMixedClassNameUsages($output, $mixedClassNameUsages);
    }

    /**
     * @param array<value-of<MemberType>, array<string, non-empty-list<CollectedUsage>>> $mixedMemberUsages
     */
    private function printMixedClassNameUsages(
        Output $output,
        array $mixedMemberUsages,
    ): void
    {
        $totalCount = array_sum(array_map('count', $mixedMemberUsages));

        if ($totalCount === 0) {
            return;
        }

        $maxExamplesToShow = 20;
        $examplesShown = 0;
        $plural = $totalCount > 1 ? 's' : '';
        $output->writeLineFormatted(sprintf('<fg=yellow>Found %d usage%s over unknown type</>:', $totalCount, $plural));

        foreach ($mixedMemberUsages as $memberType => $collectedUsages) {
            foreach ($collectedUsages as $normalizedMemberName => $usages) {
                $examplesShown++;
                $memberTypeString = $this->getMemberTypeString(MemberType::from($memberType));
                // method buckets are keyed in lowercase (case-insensitive matching), so show the original-case name from the usage
                $displayName = $usages[0]->getUsage()->getMemberRef()->getMemberName() ?? $normalizedMemberName;
                $output->writeFormatted(sprintf(' • <fg=white>%s</> %s', $displayName, $memberTypeString));

                $exampleCaller = $this->getExampleCaller($usages);
                $output->writeFormatted(sprintf(', for example in <fg=white>%s</>', $exampleCaller));

                $output->writeLineFormatted('');

                if ($examplesShown >= $maxExamplesToShow) {
                    break 2;
                }
            }
        }

        if ($totalCount > $maxExamplesToShow) {
            $output->writeLineFormatted(sprintf('... and %d more', $totalCount - $maxExamplesToShow));
        }

        $output->writeLineFormatted('');
        $output->writeLineFormatted('Thus, any member named the same is considered used, no matter its declaring class!');
        $output->writeLineFormatted('');
    }

    /**
     * @param array<value-of<MemberType>, non-empty-list<CollectedUsage>> $fullyMixedUsages
     */
    private function printMixedEverythingUsages(
        Output $output,
        array $fullyMixedUsages,
    ): void
    {
        if ($fullyMixedUsages === []) {
            return;
        }

        foreach ($fullyMixedUsages as $memberType => $collectedUsages) {
            $fullyMixedCount = count($collectedUsages);
            $memberTypeEnum = MemberType::from($memberType);
            $memberTypeString = $this->getMemberTypeString($memberTypeEnum);

            if ($memberTypeEnum === MemberType::METHOD) {
                $memberAccessString = 'call';
                $memberAccessPastTense = 'called';
            } elseif ($memberTypeEnum === MemberType::PROPERTY) {
                $memberAccessString = 'read';
                $memberAccessPastTense = 'read';
            } else {
                $memberAccessString = 'fetch';
                $memberAccessPastTense = 'fetched';
            }

            $output->writeLineFormatted(sprintf('<fg=red>Found %d UNKNOWN %s over UNKNOWN type!!</>', $fullyMixedCount, TextUtils::pluralize($fullyMixedCount, $memberAccessString)));

            foreach ($collectedUsages as $usages) {
                $output->writeLineFormatted(
                    sprintf(
                        ' • %s %s in <fg=white>%s</>',
                        $memberTypeString,
                        $memberAccessString,
                        $this->getExampleCaller([$usages]),
                    ),
                );
            }

            $output->writeLineFormatted('');
            $output->writeLineFormatted(sprintf(
                'Such usages basically break whole dead code analysis, because any %s on any class can be %s there!',
                $memberTypeString,
                $memberAccessPastTense,
            ));
            $output->writeLineFormatted('All those usages were ignored!');
            $output->writeLineFormatted('');
        }
    }

    /**
     * @param non-empty-list<CollectedUsage> $usages
     */
    private function getExampleCaller(array $usages): string
    {
        foreach ($usages as $usage) {
            $origin = $usage->getUsage()->getOrigin();

            if ($origin->getFile() !== null) {
                return $this->outputEnhancer->getOriginReference($origin);
            }
        }

        foreach ($usages as $usage) {
            $origin = $usage->getUsage()->getOrigin();
            return $this->outputEnhancer->getOriginReference($origin); // show virtual usages only as last resort
        }
    }

    /**
     * @param array<string, mixed> $analysedClasses
     */
    public function printDebugMemberUsages(
        Output $output,
        array $analysedClasses,
    ): void
    {
        if ($this->debugMembers === [] || !$output->isDebug()) {
            return;
        }

        if (!$this->analysed) {
            $output->writeLineFormatted("\n<fg=yellow>Usage debugging is unavailable in files-only analysis.</>");
            return;
        }

        if ($this->bladeDedupActive) {
            $output->writeLineFormatted('');
            $output->writeLineFormatted('<fg=yellow>Warning: Blade view-data usages are deduplicated across call sites</>');
            $output->writeLineFormatted('<fg=yellow>The report below may show fewer usages than actually exist — only the first encountered call site per class is recorded for Blade views.</>');
            $output->writeLineFormatted('<fg=yellow>To see all usages, opt out by setting deduplicateAcrossViews: false.</>');
            $output->writeLineFormatted('<fg=yellow>Opt-out may significantly increase RAM usage, see https://github.com/shipmonk-rnd/dead-code-detector/issues/349</>');
        }

        $output->writeLineFormatted("\n<fg=red>Usage debugging information:</>");

        foreach ($this->debugMembers as $memberKey => $debugMember) {
            if (!isset($debugMember['analysed'])) {
                throw new LogicException('Debug member should always have analysed flag set, markAnalysedMembers not called?');
            }

            $typeName = $debugMember['typename'];
            $operationName = $debugMember['usageWord'];

            $output->writeLineFormatted(sprintf("\n<fg=cyan>%s</> %s", $this->prettyMemberKey($memberKey), $operationName));

            if (isset($debugMember['eliminationPath'])) {
                $output->writeLineFormatted("|\n| <fg=green>Marked as alive at:</>");
                $depth = 1;

                foreach ($debugMember['eliminationPath'] as $fragmentKey => $fragmentUsage) {
                    if ($depth === 1) {
                        $entrypoint = $this->outputEnhancer->getOriginReference($fragmentUsage->getOrigin(), preferFileLine: false);
                        $output->writeLineFormatted(sprintf('| <fg=gray>entry</> <fg=white>%s</>', $entrypoint));
                    }

                    $usage = $fragmentUsage instanceof ClassUsage
                        ? self::CLASS_USAGE_WORD
                        : $this->getUsageWord($fragmentUsage->getMemberType(), $fragmentUsage->getAccessType());
                    $indent = str_repeat('  ', $depth) . "<fg=gray>$usage</> ";

                    $nextFragmentUsage = next($debugMember['eliminationPath']);
                    $nextFragmentUsageOrigin = $nextFragmentUsage !== false ? $nextFragmentUsage->getOrigin() : null;

                    $pathFragment = $nextFragmentUsageOrigin === null
                        ? $this->prettyMemberKey($fragmentKey)
                        : $this->outputEnhancer->getOriginLink($nextFragmentUsageOrigin, $this->prettyMemberKey($fragmentKey));

                    $output->writeLineFormatted(sprintf('| %s<fg=white>%s</>', $indent, $pathFragment));

                    $depth++;
                }
            } elseif (!isset($analysedClasses[$typeName])) {
                $output->writeLineFormatted("|\n| <fg=yellow>Not defined within analysed files!</>");
            } elseif (!$debugMember['analysed']) {
                $output->writeLineFormatted("|\n| <fg=yellow>Detection not enabled for this member type and access!</>");

            } elseif (isset($debugMember['usages'])) {
                $output->writeLineFormatted("|\n| <fg=yellow>Dead because:</>");

                if ($this->allUsagesExcluded($debugMember['usages'])) {
                    $output->writeLineFormatted('| all usages are excluded');
                } else {
                    $output->writeLineFormatted('| all usages originate in unused code');
                }
            }

            if (isset($debugMember['usages'])) {
                $plural = count($debugMember['usages']) > 1 ? 's' : '';
                $output->writeLineFormatted(sprintf("|\n| <fg=green>Found %d usage%s:</>", count($debugMember['usages']), $plural));

                foreach ($debugMember['usages'] as $collectedUsage) {
                    $origin = $collectedUsage->getUsage()->getOrigin();
                    $output->writeFormatted(sprintf('|  • <fg=white>%s</>', $this->outputEnhancer->getOriginReference($origin)));

                    if ($collectedUsage->isExcluded()) {
                        $output->writeFormatted(sprintf(' - <fg=yellow>excluded by %s excluder</>', $collectedUsage->getExcludedBy()));
                    }

                    $output->writeLineFormatted('');
                }
            } elseif (isset($debugMember['neverReported'])) {
                $output->writeLineFormatted(sprintf("|\n| <fg=yellow>Is never reported as dead: %s</>", $debugMember['neverReported']));
            } else {
                $output->writeLineFormatted("|\n| <fg=yellow>No usages found</>");
            }

            $output->writeLineFormatted('');
        }
    }

    private function prettyMemberKey(string $memberKey): string
    {
        if (
            !str_contains($memberKey, 'm/')
            && !str_contains($memberKey, 'c/')
            && !str_contains($memberKey, 'e/')
            && !str_contains($memberKey, 'pr/')
            && !str_contains($memberKey, 'pw/')
            && !str_contains($memberKey, 't/')
        ) {
            throw new LogicException("Invalid member key format: '$memberKey'");
        }

        [, $pretty] = explode('/', $memberKey, 2); // @phpstan-ignore offsetAccess.notFound (Ensured by exception above)
        return $pretty;
    }

    /**
     * @param list<string> $alternativeKeys
     */
    public function recordUsage(
        CollectedUsage|CollectedClassUsage $collectedUsage,
        array $alternativeKeys,
    ): void
    {
        if ($this->debugMembers === []) {
            return;
        }

        if ($alternativeKeys === [] && $collectedUsage instanceof CollectedUsage) {
            // this can happen for references outside analysed files
            $originalRef = $collectedUsage->getUsage()->getMemberRef();
            $accessType = $collectedUsage->getUsage()->getAccessType();
            $memberKeys = $originalRef->hasKnownClass() && $originalRef->hasKnownMember()
                    ? $originalRef->toKeys($accessType)
                    : [];
        } else {
            $memberKeys = $alternativeKeys;
        }

        foreach ($memberKeys as $memberKey) {
            if (!isset($this->debugMembers[$memberKey])) {
                continue;
            }

            $this->debugMembers[$memberKey]['usages'][] = $collectedUsage;
        }
    }

    /**
     * @param array<string, BlackMember> $blackMembers
     * @param array<string, BlackClass> $blackClasses
     */
    public function markAnalysedMembers(
        array $blackMembers,
        array $blackClasses,
    ): void
    {
        $this->analysed = true;

        foreach ($this->debugMembers as $memberKey => $debugMember) {
            $this->debugMembers[$memberKey]['analysed'] = isset($blackMembers[$memberKey]) || isset($blackClasses[$memberKey]);
        }
    }

    public function recordEdgeUsage(
        string $callerKey,
        string $calleeKey,
        ClassMemberUsage|ClassUsage $usage,
    ): void
    {
        if ($this->debugMembers === []) {
            return;
        }

        $this->edgeUsages[$callerKey][$calleeKey] = $usage;
    }

    public function recordEntryUsage(
        string $memberKey,
        ClassMemberUsage|ClassUsage $usage,
    ): void
    {
        if ($this->debugMembers === []) {
            return;
        }

        $this->entryUsages[$memberKey] ??= $usage;
    }

    /**
     * @param array<string, string|null> $callers memberKey => the member that the walk came from, null for an entry point
     */
    public function markMemberAsWhite(
        BlackMember $blackMember,
        string $whiteMemberKey,
        array $callers,
    ): void
    {
        if ($this->debugMembers === []) {
            return;
        }

        $memberKeys = $blackMember->getMember()->toKeys($blackMember->getAccessType());

        foreach ($memberKeys as $memberKey) {
            if (!isset($this->debugMembers[$memberKey])) {
                continue;
            }

            $this->debugMembers[$memberKey]['eliminationPath'] = $this->buildEliminationPath($whiteMemberKey, $callers);
        }
    }

    /**
     * @param array<string, string|null> $callers key => the node that the walk came from, null for an entry point
     */
    public function markClassAsWhite(
        string $classKey,
        array $callers,
    ): void
    {
        if (isset($this->debugMembers[$classKey])) {
            $this->debugMembers[$classKey]['eliminationPath'] = $this->buildEliminationPath($classKey, $callers);
        }
    }

    /**
     * @param array<string, string|null> $callers
     * @return array<string, ClassMemberUsage|ClassUsage> memberKey => usage, from the entry point to the member
     */
    private function buildEliminationPath(
        string $memberKey,
        array $callers,
    ): array
    {
        $path = [];

        while (($callerKey = $callers[$memberKey] ?? null) !== null) {
            $path[$memberKey] = $this->edgeUsages[$callerKey][$memberKey] ?? throw new LogicException("Usage of edge $callerKey -> $memberKey was not recorded");
            $memberKey = $callerKey;
        }

        $path[$memberKey] = $this->entryUsages[$memberKey] ?? throw new LogicException("Usage of entry point $memberKey was not recorded");

        return array_reverse($path, true);
    }

    /**
     * @param value-of<NeverReportedReason> $reason
     */
    public function markMemberAsNeverReported(
        BlackMember $blackMember,
        string $reason,
    ): void
    {
        if ($this->debugMembers === []) {
            return;
        }

        $memberKeys = $blackMember->getMember()->toKeys($blackMember->getAccessType());

        foreach ($memberKeys as $memberKey) {
            if (!isset($this->debugMembers[$memberKey])) {
                continue;
            }

            $this->debugMembers[$memberKey]['neverReported'] = $reason;
        }
    }

    /**
     * @param list<string> $debugMembers
     * @return array<string, array{typename: string, usageWord: string, usages?: list<CollectedUsage|CollectedClassUsage>, eliminationPath?: array<string, ClassMemberUsage|ClassUsage>, neverReported?: value-of<NeverReportedReason>}>
     */
    private function buildDebugMemberKeys(array $debugMembers): array
    {
        $result = [];

        foreach ($debugMembers as $debugMember) {
            if (!str_contains($debugMember, '::')) { // the class itself
                $normalizedClass = ltrim($debugMember, '\\');

                if (!$this->reflectionProvider->hasClass($normalizedClass)) {
                    throw new LogicException("Class '$normalizedClass' does not exist");
                }

                $className = $this->reflectionProvider->getClass($normalizedClass)->getName();
                $result[DeadCodeRule::buildClassKey($className)] = [
                    'typename' => $className,
                    'usageWord' => self::CLASS_USAGE_WORD,
                ];
                continue;
            }

            [$class, $memberName] = explode('::', $debugMember);
            $normalizedClass = ltrim($class, '\\');
            $memberName = ltrim($memberName, '$');

            if (!$this->reflectionProvider->hasClass($normalizedClass)) {
                throw new LogicException("Class '$normalizedClass' does not exist");
            }

            $classReflection = $this->reflectionProvider->getClass($normalizedClass);

            if (ReflectionHelper::hasOwnMethod($classReflection, $memberName)) {
                $accessTypes = [AccessType::READ];
                $ref = (new ClassMethodRef($normalizedClass, $memberName, possibleDescendant: false));

            } elseif (ReflectionHelper::hasOwnConstant($classReflection, $memberName)) {
                $accessTypes = [AccessType::READ];
                $ref = (new ClassConstantRef($normalizedClass, $memberName, possibleDescendant: false, isEnumCase: TrinaryLogic::createNo()));

            } elseif (ReflectionHelper::hasOwnEnumCase($classReflection, $memberName)) {
                $accessTypes = [AccessType::READ];
                $ref = (new ClassConstantRef($normalizedClass, $memberName, possibleDescendant: false, isEnumCase: TrinaryLogic::createYes()));

            } elseif (ReflectionHelper::hasOwnProperty($classReflection, $memberName)) {
                $accessTypes = [AccessType::READ, AccessType::WRITE];
                $ref = (new ClassPropertyRef($normalizedClass, $memberName, possibleDescendant: false));

            } else {
                throw new LogicException("Member '$memberName' does not exist directly in '$normalizedClass'");
            }

            foreach ($accessTypes as $accessType) {
                $newKeys = $ref->toKeys($accessType);
                if (count($newKeys) !== 1) {
                    throw new LogicException('Found definition should always relate to single member, but got: ' . implode(', ', $newKeys));
                }
                $result[$newKeys[0]] = [
                    'typename' => $normalizedClass,
                    'usageWord' => $this->getUsageWord($ref->getMemberType(), $accessType),
                ];
            }
        }

        return $result;
    }

    /**
     * @param list<CollectedUsage|CollectedClassUsage> $collectedUsages
     */
    private function allUsagesExcluded(array $collectedUsages): bool
    {
        foreach ($collectedUsages as $collectedUsage) {
            if (!$collectedUsage->isExcluded()) {
                return false;
            }
        }

        return true;
    }

    private function getUsageWord(
        MemberType $memberType,
        AccessType $accessType,
    ): string
    {
        return match ($memberType) {
            MemberType::METHOD => 'calls',
            MemberType::CONSTANT => 'fetches',
            MemberType::PROPERTY => $accessType === AccessType::READ ? 'reads' : 'writes',
        };
    }

    private function getMemberTypeString(MemberType $memberType): string
    {
        return match ($memberType) {
            MemberType::METHOD => 'method',
            MemberType::CONSTANT => 'constant',
            MemberType::PROPERTY => 'property',
        };
    }

}
