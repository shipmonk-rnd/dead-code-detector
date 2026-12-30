<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Rule;

use Closure;
use Composer\InstalledVersions;
use Composer\Semver\VersionParser;
use Generator;
use LogicException;
use PharData;
use PhpatProvider\RegisteredArchitectureTest;
use PhpParser\Node;
use PHPStan\Analyser\Error;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Command\AnalysisResult;
use PHPStan\Command\ErrorFormatter\ErrorFormatter;
use PHPStan\Command\Output;
use PHPStan\DependencyInjection\Container;
use PHPStan\File\SimpleRelativePathHelper;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\RuleTestCase as OriginalRuleTestCase;
use PHPStan\Type\Doctrine\ObjectMetadataResolver;
use PHPStan\Type\FileTypeMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\MockObject\MockObject;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionEnumUnitCase;
use ReflectionMethod;
use ReflectionProperty;
use ShipMonk\PHPStan\DeadCode\Cache\UsageCacheStorage;
use ShipMonk\PHPStan\DeadCode\Collector\ClassDefinitionCollector;
use ShipMonk\PHPStan\DeadCode\Collector\ConstantFetchCollector;
use ShipMonk\PHPStan\DeadCode\Collector\MethodCallCollector;
use ShipMonk\PHPStan\DeadCode\Collector\PropertyAccessCollector;
use ShipMonk\PHPStan\DeadCode\Collector\ProvidedUsagesCollector;
use ShipMonk\PHPStan\DeadCode\Compatibility\BackwardCompatibilityChecker;
use ShipMonk\PHPStan\DeadCode\Composer\ComposerIntrospector;
use ShipMonk\PHPStan\DeadCode\Debug\DebugUsagePrinter;
use ShipMonk\PHPStan\DeadCode\Enum\MemberType;
use ShipMonk\PHPStan\DeadCode\Error\BlackMember;
use ShipMonk\PHPStan\DeadCode\Excluder\MemberUsageExcluder;
use ShipMonk\PHPStan\DeadCode\Excluder\MixedUsageExcluder;
use ShipMonk\PHPStan\DeadCode\Excluder\TestsUsageExcluder;
use ShipMonk\PHPStan\DeadCode\Formatter\ChangeVisibilityFormatter;
use ShipMonk\PHPStan\DeadCode\Formatter\FilterOutUnmatchedInlineIgnoresFormatter;
use ShipMonk\PHPStan\DeadCode\Formatter\RemoveDeadCodeFormatter;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMemberUsage;
use ShipMonk\PHPStan\DeadCode\Hierarchy\ClassHierarchy;
use ShipMonk\PHPStan\DeadCode\Output\OutputEnhancer;
use ShipMonk\PHPStan\DeadCode\Provider\ApiPhpDocUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\BehatUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\BladeUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\BuiltinUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\ComposerUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\DoctrineUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\EloquentUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\EnumUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\LaravelTestLifecycleUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\LaravelUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\LatteUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\MemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\NetteTesterUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\NetteUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\PhpatUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\PhpBenchUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\PhpStanUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\PhpUnitUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\ReflectionBasedMemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\ReflectionUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\StreamWrapperUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\SymfonyUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\TemplateViewDataTraverser;
use ShipMonk\PHPStan\DeadCode\Provider\TwigUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VendorUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;
use ShipMonk\PHPStan\DeadCode\Transformer\ChangeVisibilityTransformer;
use ShipMonk\PHPStan\DeadCode\Transformer\FileSystem;
use ShipMonk\PHPStan\DeadCode\Visibility\TooWideVisibilityAnalyser;
use ShipMonk\PHPStanDev\RuleTestCase as ShipMonkRuleTestCase;
use Throwable;
use Traversable;
use function array_filter;
use function array_map;
use function array_merge;
use function basename;
use function count;
use function exec;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function implode;
use function in_array;
use function is_array;
use function iterator_to_array;
use function ob_end_clean;
use function ob_start;
use function preg_match;
use function preg_replace;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;
use function var_export;
use const PHP_BINARY;

/**
 * @extends ShipMonkRuleTestCase<DeadCodeRule>
 */
final class DeadCodeRuleTest extends ShipMonkRuleTestCase
{

    /**
     * @var list<string>
     */
    private array $debugMembers = [];

    private bool $trackMixedAccess = true;

    private bool $emitErrorsInGroups = true;

    private bool $unwrapGroupedErrors = true;

    private bool $providersEnabled = true;

    private bool $detectDeadMethods = true;

    private bool $detectDeadConstants = true;

    private bool $detectDeadEnumCases = true;

    private bool $detectNeverReadProperties = true;

    private bool $detectNeverWrittenProperties = true;

    private bool $detectTooWideVisibility = false;

    private ?DeadCodeRule $rule = null;

    private ?UsageCacheStorage $usageCacheStorage = null;

    private ?string $editorUrl = null;

    protected function getRule(): DeadCodeRule
    {
        $container = $this->createMock(Container::class);
        $container->expects(self::any())
            ->method('getParameter')
            ->willReturn(['debug' => ['usagesOf' => $this->debugMembers]]);

        if ($this->rule === null) {
            $this->rule = new DeadCodeRule(
                new DebugUsagePrinter(
                    $container,
                    $this->createOutputEnhancer(),
                    self::createReflectionProvider(),
                    ['enabled' => false, 'deduplicateAcrossViews' => false],
                ),
                $this->getUsageCacheStorage(),
                $classHierarchy = new ClassHierarchy(),
                new TooWideVisibilityAnalyser($classHierarchy, self::createReflectionProvider(), $this->detectTooWideVisibility, $this->detectTooWideVisibility, $this->detectTooWideVisibility),
                $this->detectDeadMethods,
                $this->detectDeadConstants,
                $this->detectDeadEnumCases,
                $this->detectNeverReadProperties,
                $this->detectNeverWrittenProperties,
                !$this->emitErrorsInGroups,
                new BackwardCompatibilityChecker([], trackMixedAccessParameterValue: null),
            );
        }

        return $this->rule;
    }

    /**
     * @return list<Collector<Node, mixed>>
     */
    protected function getCollectors(): array
    {
        $reflectionProvider = self::createReflectionProvider();

        $usageCacheStorage = $this->getUsageCacheStorage();

        return [
            new ProvidedUsagesCollector(
                $usageCacheStorage,
                $reflectionProvider,
                $this->getMemberUsageProviders(),
                $this->getMemberUsageExcluders(),
            ),
            new ClassDefinitionCollector($reflectionProvider),
            new MethodCallCollector($usageCacheStorage, $this->getMemberUsageExcluders()),
            new ConstantFetchCollector($usageCacheStorage, $reflectionProvider, self::getContainer()->getByType(FileTypeMapper::class), $this->getMemberUsageExcluders()),
            new PropertyAccessCollector($usageCacheStorage, $reflectionProvider, [__DIR__ . '/data/'], $this->getMemberUsageExcluders()),
        ];
    }

    private function getUsageCacheStorage(): UsageCacheStorage
    {
        if ($this->usageCacheStorage === null) {
            $this->usageCacheStorage = new UsageCacheStorage(__DIR__ . '/../../cache', offloadCollectorData: true, editorMode: false);
        }

        return $this->usageCacheStorage;
    }

    /**
     * @param string|non-empty-list<string> $files
     */
    #[DataProvider('provideFiles')]
    public function testDead(
        $files,
        bool $requirementsMet = true,
    ): void
    {
        $this->emitErrorsInGroups = false;
        $this->doTestDead($files, $requirementsMet);
    }

    /**
     * @param string|non-empty-list<string> $files
     */
    #[DataProvider('provideFiles')]
    public function testDeadWithGroups(
        $files,
        bool $requirementsMet = true,
    ): void
    {
        $this->doTestDead($files, $requirementsMet);
    }

    public function testVendorInPharOutsideVendorDir(): void
    {
        // e.g. phpstan.phar used from a location outside vendor
        // PharData (unlike Phar) can create archives even with phar.readonly=1
        $archivePath = sys_get_temp_dir() . '/dead-code-detector-' . uniqid() . '.tar';
        $archive = new PharData($archivePath);
        $archive->addFromString('PharLibraryInterface.php', <<<'PHP'
            <?php declare(strict_types = 1);

            namespace PharLibrary;

            interface PharLibraryInterface
            {

                public function callback(): void;

            }
            PHP);

        try {
            require_once "phar://{$archivePath}/PharLibraryInterface.php";

            $this->analyzeFiles([__DIR__ . '/data/providers/vendor-phar.php']);
        } finally {
            unlink($archivePath);
        }
    }

    /**
     * Ensure we test real PHP code
     * - mainly targets invalid class/trait/iface compositions
     */
    #[RequiresPhp('>= 8.5')]
    public function testNoFatalError(): void
    {
        $required = [];

        $fileProviders = array_merge(
            iterator_to_array(self::provideFiles(), false),
            iterator_to_array(self::provideGroupingFiles(), false),
            iterator_to_array(self::provideAutoRemoveFiles(), false),
        );

        foreach ($fileProviders as $args) {
            $files = is_array($args[0]) ? $args[0] : [$args[0]];

            foreach ($files as $file) {
                if (isset($required[$file])) {
                    continue;
                }

                try {
                    ob_start();
                    require_once $file;
                    ob_end_clean();
                } catch (Throwable $e) {
                    self::fail("Fatal error in {$e->getFile()}:{$e->getLine()}:\n {$e->getMessage()}");
                }

                $required[$file] = true;
            }
        }

        $this->expectNotToPerformAssertions();
    }

    /**
     * @param string|non-empty-list<string> $files
     */
    private function doTestDead(
        $files,
        bool $requirementsMet,
    ): void
    {
        if (!$requirementsMet) {
            self::markTestSkipped('Requirements not met');
        }

        $this->analyzeFiles(is_array($files) ? $files : [$files]);
    }

    /**
     * @param non-empty-list<string> $files
     */
    #[DataProvider('provideTooWideVisibilityFiles')]
    public function testTooWideVisibility(array $files): void
    {
        $this->detectOnlyTooWideVisibility();
        $this->analyzeFiles($files);
    }

    /**
     * Applies all fixes and executes the result. PHP must accept the new visibility of each member.
     *
     * @param non-empty-list<string> $files
     */
    #[DataProvider('provideTooWideVisibilityFiles')]
    public function testCodeWithFixedVisibilityRuns(array $files): void
    {
        $this->detectOnlyTooWideVisibility();
        $changes = [];

        foreach ($this->gatherAnalyserErrors($files) as $error) {
            if (!$this->isTooWideVisibilityError($error)) {
                continue;
            }

            /** @var array{className: string, memberName: string, memberType: value-of<MemberType>, newVisibility: int} $metadata */
            $metadata = $error->getMetadata();
            $changes[$error->getFile()][$metadata['className']][$metadata['memberType']][$metadata['memberName']] = $metadata['newVisibility'];
        }

        $script = "<?php error_reporting(E_ALL); set_error_handler(static function (\$n, \$m) { throw new ErrorException(\$m); });\n";
        $calls = '';
        $tempFiles = [];

        foreach ($files as $file) {
            $code = file_get_contents($file);
            self::assertNotFalse($code);

            if (isset($changes[$file])) {
                $code = (new ChangeVisibilityTransformer($changes[$file]))->transformCode($code);
            }

            $tempFile = sys_get_temp_dir() . '/dcd-visibility-' . uniqid() . '-' . basename($file);
            file_put_contents($tempFile, $code);
            $tempFiles[] = $tempFile;
            $script .= 'require ' . var_export($tempFile, true) . ";\n";

            if (preg_match('~^namespace ([\w\\\\]+);~m', $code, $namespaceMatch) === 1 && preg_match('~^function test\(\)~m', $code) === 1) {
                $calls .= "\\{$namespaceMatch[1]}\\test();\n";
            }
        }

        $scriptFile = sys_get_temp_dir() . '/dcd-visibility-' . uniqid() . '-run.php';
        file_put_contents($scriptFile, $script . $calls);
        $tempFiles[] = $scriptFile;

        exec(PHP_BINARY . ' ' . $scriptFile . ' 2>&1', $output, $exitCode);

        foreach ($tempFiles as $tempFile) {
            unlink($tempFile);
        }

        self::assertSame(0, $exitCode, implode("\n", $output));
    }

    public function testVendorAncestorLimitsVisibilityWithoutProviders(): void
    {
        $this->detectOnlyTooWideVisibility();
        $this->providersEnabled = false;
        $this->analyzeFiles([__DIR__ . '/data/visibility/vendor-floor.php']);
    }

    public function testDeadMemberGetsNoVisibilityError(): void
    {
        $this->detectTooWideVisibility = true;
        $this->analyzeFiles([__DIR__ . '/data/visibility-dead/dead.php']);
    }

    public function testChangeVisibilityFormatter(): void
    {
        $this->detectOnlyTooWideVisibility();
        $file = __DIR__ . '/data/visibility/modifiers.php';
        $written = null;

        $fileSystem = $this->createMock(FileSystem::class);
        $fileSystem->expects(self::once())
            ->method('read')
            ->willReturnCallback(static fn (string $path): string => (string) file_get_contents($path));
        $fileSystem->expects(self::once())
            ->method('write')
            ->willReturnCallback(static function (string $path, string $content) use (&$written): void {
                $written = $content;
            });

        $messages = [];
        $output = $this->createMock(Output::class);
        $output->method('writeLineFormatted')
            ->willReturnCallback(static function (string $message) use (&$messages): void {
                $messages[] = $message;
            });

        $exitCode = (new ChangeVisibilityFormatter($fileSystem))->formatErrors($this->createAnalysisResult($this->gatherAnalyserErrors([$file])), $output);

        self::assertSame(0, $exitCode);
        self::assertIsString($written);
        self::assertStringContainsString('    private const FINAL_CONST = 1;', $written);
        self::assertStringContainsString('    private const NO_MODIFIER = 2;', $written);
        self::assertStringContainsString('    public const GROUP_A = 3, GROUP_B = 4;', $written);
        self::assertStringContainsString('        private readonly int $promoted = 0,', $written);
        self::assertStringContainsString('    private function finalMethod(): int', $written);
        self::assertStringContainsString('    private function noModifier(): int', $written);
        self::assertContains('Changed visibility of 6 members in 1 files.', $messages);
    }

    /**
     * @return iterable<string, array{non-empty-list<string>}>
     */
    public static function provideTooWideVisibilityFiles(): iterable
    {
        $files = glob(__DIR__ . '/data/visibility/*.php');
        self::assertNotFalse($files);

        foreach ($files as $file) {
            yield basename($file) => [[$file]];
        }

        yield 'excluded usages' => [[
            __DIR__ . '/data/visibility/excluded/src/service.php',
            __DIR__ . '/data/visibility/excluded/tests/service-test.php',
        ]];
    }

    private function detectOnlyTooWideVisibility(): void
    {
        $this->detectTooWideVisibility = true;
        $this->detectDeadMethods = false;
        $this->detectDeadConstants = false;
        $this->detectDeadEnumCases = false;
        $this->detectNeverReadProperties = false;
        $this->detectNeverWrittenProperties = false;
    }

    private function isTooWideVisibilityError(Error $error): bool
    {
        return str_starts_with((string) $error->getIdentifier(), 'shipmonk.tooWideVisibility.');
    }

    public function testMixedCallsTracked(): void
    {
        $this->analyzeFiles([__DIR__ . '/data/methods/mixed/tracked.php']);
        $this->analyzeFiles([__DIR__ . '/data/constants/mixed/tracked.php']);
        $this->analyzeFiles([__DIR__ . '/data/properties/mixed/tracked.php']);
    }

    public function testMixedCallsNotTracked(): void
    {
        $this->trackMixedAccess = false;
        $this->analyzeFiles([__DIR__ . '/data/methods/mixed/untracked.php']);
        $this->analyzeFiles([__DIR__ . '/data/constants/mixed/untracked.php']);
        $this->analyzeFiles([__DIR__ . '/data/properties/mixed/untracked.php']);
    }

    public function testDiagnoseMixedCalls(): void
    {
        $this->analyzeFiles([__DIR__ . '/data/methods/mixed/tracked.php']);
        $rule = $this->getRule();

        $actualOutput = '';
        $rule->print($this->getOutputMock($actualOutput));

        $ec = ''; // hack editorconfig checker to ignore wrong indentation
        $expectedOutput = <<<"OUTPUT"
        <fg=yellow>Found 4 usages over unknown type</>:
        $ec • <fg=white>getter1</> method, for example in <fg=white>data/methods/mixed/tracked.php:47</>
        $ec • <fg=white>getter2</> method, for example in <fg=white>data/methods/mixed/tracked.php:51</>
        $ec • <fg=white>getter3</> method, for example in <fg=white>data/methods/mixed/tracked.php:54</>
        $ec • <fg=white>staticMethod</> method, for example in <fg=white>data/methods/mixed/tracked.php:59</>

        Thus, any member named the same is considered used, no matter its declaring class!


        OUTPUT;

        self::assertSame($expectedOutput, $actualOutput);
    }

    public function testDiagnoseFullyMixedCalls(): void
    {
        $this->analyzeFiles([__DIR__ . '/data/mixed-member/full-mixed-method.php']);
        $rule = $this->getRule();

        $actualOutput = '';
        $rule->print($this->getOutputMock($actualOutput));

        $ec = ''; // hack editorconfig checker to ignore wrong indentation
        $expectedOutput = <<<"OUTPUT"
        <fg=red>Found 1 UNKNOWN call over UNKNOWN type!!</>
        $ec • method call in <fg=white>data/mixed-member/full-mixed-method.php:12</>

        Such usages basically break whole dead code analysis, because any method on any class can be called there!
        All those usages were ignored!


        OUTPUT;

        self::assertSame($expectedOutput, $actualOutput);
    }

    public function testDiagnoseFullyMixedFetches(): void
    {
        $this->analyzeFiles([__DIR__ . '/data/mixed-member/full-mixed-const.php']);
        $rule = $this->getRule();

        $actualOutput = '';
        $rule->print($this->getOutputMock($actualOutput));

        $ec = ''; // hack editorconfig checker to ignore wrong indentation
        $expectedOutput = <<<"OUTPUT"
        <fg=red>Found 1 UNKNOWN fetch over UNKNOWN type!!</>
        $ec • constant fetch in <fg=white>data/mixed-member/full-mixed-const.php:12</>

        Such usages basically break whole dead code analysis, because any constant on any class can be fetched there!
        All those usages were ignored!


        OUTPUT;

        self::assertSame($expectedOutput, $actualOutput);
    }

    public function testDebugUsage(): void
    {
        $this->debugMembers = [
            'DateTime::format',
            'DebugAlternative\Foo::foo',
            'DebugCtor\Foo::__construct',
            'DebugBuiltin\Iter::getIterator',
            'DebugEnum\Foo::Two',
            'DebugExclude\Foo::mixedExcluder1',
            'DebugExclude\Foo::mixedExcluder2',
            'DebugNever\Foo::__get',
            'DebugVirtual\FooTest::testFoo',
            'DebugGlobal\Foo::chain2',
            'DebugMixed\Foo::any',
            'DebugMixedMember\Foo::method',
            'DebugCycle\Foo::__construct',
            'DebugRegular\Another::call',
            'DebugUnsupported\Foo::notDead',
            'DebugZero\Foo::__construct',
            'DebugProperty\Foo::prop',
        ];
        $this->analyzeFiles([
            __DIR__ . '/data/debug/alternative.php',
            __DIR__ . '/data/debug/builtin.php',
            __DIR__ . '/data/debug/ctor.php',
            __DIR__ . '/data/debug/enum.php',
            __DIR__ . '/data/debug/exclude.php',
            __DIR__ . '/data/debug/cycle.php',
            __DIR__ . '/data/debug/foreign.php',
            __DIR__ . '/data/debug/global.php',
            __DIR__ . '/data/debug/mixed.php',
            __DIR__ . '/data/debug/mixed-member.php',
            __DIR__ . '/data/debug/never.php',
            __DIR__ . '/data/debug/property.php',
            __DIR__ . '/data/debug/reflection.php',
            __DIR__ . '/data/debug/regular.php',
            __DIR__ . '/data/debug/unsupported.php',
            __DIR__ . '/data/debug/virtual.php',
            __DIR__ . '/data/debug/zero.php',
        ]);
        $rule = $this->getRule();

        $actualOutput = '';
        $rule->print($this->getOutputMock($actualOutput));

        $expectedOutput = file_get_contents(__DIR__ . '/data/debug/expected_output.txt');
        self::assertNotFalse($expectedOutput);
        self::assertSame($expectedOutput . "\n", $this->trimFgColors($actualOutput));
    }

    public function testDebugUsageWithExcludedMixed(): void
    {
        $this->trackMixedAccess = false;
        $this->debugMembers = ['DebugMixed\Foo::any'];
        $this->analyse([__DIR__ . '/data/debug/mixed.php'], [
            [
                'Unused DebugMixed\Foo::any (all usages excluded by usageOverMixed excluder)',
                7,
            ],
        ]);
        $rule = $this->getRule();

        $actualOutput = '';
        $rule->print($this->getOutputMock($actualOutput));
        $expectedOutput = <<<'OUTPUT'

        Usage debugging information:

        DebugMixed\Foo::any calls
        |
        | Dead because:
        | all usages are excluded
        |
        | Found 1 usage:
        |  • data/debug/mixed.php:13 - excluded by usageOverMixed excluder

        OUTPUT;

        self::assertSame($expectedOutput . "\n", $this->trimFgColors($actualOutput));
    }

    public function testDebugUsageWithDisabledAnalysis(): void
    {
        $this->detectDeadMethods = false;
        $this->detectDeadConstants = false;
        $this->detectDeadEnumCases = false;
        $this->detectNeverReadProperties = false;
        $this->detectNeverWrittenProperties = false;

        $this->debugMembers = [
            'DebugAnalysisDisabled\X::property',
            'DebugAnalysisDisabled\X::CONSTANT',
            'DebugAnalysisDisabled\X::method',
        ];
        $this->analyzeFiles([__DIR__ . '/data/debug/analysis-disabled.php']);
        $rule = $this->getRule();

        $actualOutput = '';
        $rule->print($this->getOutputMock($actualOutput));

        $expectedOutput = file_get_contents(__DIR__ . '/data/debug/analysis-disabled-expected.txt');
        self::assertNotFalse($expectedOutput);
        self::assertSame($expectedOutput . "\n", $this->trimFgColors($actualOutput));
    }

    public function testDebugUsageSkippedInOnlyFilesAnalysis(): void
    {
        $this->debugMembers = ['DateTime::format'];

        $rule = $this->getRule();

        $actualOutput = '';
        $rule->print($this->getOutputMock($actualOutput));

        $expectedOutput = <<<'OUTPUT'

        Usage debugging is unavailable in files-only analysis.
        OUTPUT;

        self::assertSame($expectedOutput . "\n", $this->trimFgColors($actualOutput));
    }

    public function testDebugUsageOriginLink(): void
    {
        $this->editorUrl = '( %relFile% at line %line% )';
        $this->debugMembers = ['DebugTrait\User::foo'];

        $this->analyse([__DIR__ . '/data/debug/trait-1.php', __DIR__ . '/data/debug/trait-2.php'], []);
        $rule = $this->getRule();

        $actualOutput = '';
        $rule->print($this->getOutputMock($actualOutput));
        $expectedOutput = <<<'OUTPUT'

        Usage debugging information:

        DebugTrait\User::foo calls
        |
        | Marked as alive at:
        | entry <href=( data/debug/trait-2.php at line 11 )>data/debug/trait-2.php:11</>
        |   calls <href=( data/debug/trait-1.php at line 10 )>DebugTrait\TrueOrigin::origin:10</>
        |     calls DebugTrait\User::foo
        |
        | Found 1 usage:
        |  • <href=( data/debug/trait-1.php at line 10 )>data/debug/trait-1.php:10</>

        OUTPUT;

        self::assertSame($expectedOutput . "\n", $this->trimFgColors($actualOutput));
    }

    #[DataProvider('provideDebugUsageInvalidArgs')]
    public function testDebugUsageInvalidArgs(
        string $member,
        string $error,
    ): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($error);

        $this->debugMembers = [$member];
        $this->analyzeFiles([__DIR__ . '/data/debug/alternative.php']);
        $this->getRule();
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function provideDebugUsageInvalidArgs(): array
    {
        return [
            'method not owned' => ['DebugAlternative\Clazz::foo', "Member 'foo' does not exist directly in 'DebugAlternative\Clazz'"],
            'method not declared' => ['DebugAlternative\Clazz::__construct', "Member '__construct' does not exist directly in 'DebugAlternative\Clazz'"],
            'no method' => ['DebugAlternative\Clazz::xyz', "Member 'xyz' does not exist directly in 'DebugAlternative\Clazz'"],
            'no class' => ['InvalidClass::foo', "Class 'InvalidClass' does not exist"],
            'invalid format' => ['InvalidFormat', "Invalid debug member format: 'InvalidFormat', expected 'ClassName::memberName'"],
        ];
    }

    /**
     * @param string|non-empty-list<string> $files
     */
    #[DataProvider('provideFiles')]
    public function testDetectionCanBeDisabled(
        $files,
        bool $requirementsMet = true,
    ): void
    {
        if (!$requirementsMet) {
            self::markTestSkipped('Requirements not met');
        }

        $this->detectDeadMethods = false;
        $this->detectDeadConstants = false;
        $this->detectDeadEnumCases = false;
        $this->detectNeverReadProperties = false;

        $ownIdentifiers = [
            DeadCodeRule::IDENTIFIER_METHOD,
            DeadCodeRule::IDENTIFIER_CONSTANT,
            DeadCodeRule::IDENTIFIER_ENUM_CASE,
            DeadCodeRule::IDENTIFIER_PROPERTY_NEVER_READ,
        ];
        $filterOwnErrors = static fn (Error $error): bool => in_array($error->getIdentifier(), $ownIdentifiers, strict: true);

        $filesArray = is_array($files) ? $files : [$files];
        self::assertCount(0, array_filter($this->gatherAnalyserErrors($filesArray), $filterOwnErrors));
    }

    public function testMethodDetectionCanBeDisabled(): void
    {
        $this->detectDeadMethods = false;
        $this->analyse([__DIR__ . '/data/other/member-types.php'], [
            ['Unused MemberTypes\Clazz::CONSTANT', 7],
            ['Unused MemberTypes\MyEnum::EnumCase', 25],
            ['Property MemberTypes\Address::$zip is never read', 38],
            ['Property MemberTypes\Address::$address is never written', 31],
            ['Property MemberTypes\Address::$country is never written', 37],
            ['Property MemberTypes\Address::$zip is never written', 38],
        ]);
    }

    public function testConstantDetectionCanBeDisabled(): void
    {
        $this->detectDeadConstants = false;
        $this->analyse([__DIR__ . '/data/other/member-types.php'], [
            ['Unused MemberTypes\MyEnum::EnumCase', 25],
            ['Unused MemberTypes\Clazz::method', 10],
            ['Property MemberTypes\Address::$zip is never read', 38],
            ['Property MemberTypes\Address::$address is never written', 31],
            ['Property MemberTypes\Address::$country is never written', 37],
            ['Property MemberTypes\Address::$zip is never written', 38],
        ]);
    }

    public function testEnumCaseDetectionCanBeDisabled(): void
    {
        $this->detectDeadEnumCases = false;
        $this->analyse([__DIR__ . '/data/other/member-types.php'], [
            ['Unused MemberTypes\Clazz::CONSTANT', 7],
            ['Unused MemberTypes\Clazz::method', 10],
            ['Property MemberTypes\Address::$zip is never read', 38],
            ['Property MemberTypes\Address::$address is never written', 31],
            ['Property MemberTypes\Address::$country is never written', 37],
            ['Property MemberTypes\Address::$zip is never written', 38],
        ]);
    }

    public function testPropertyReadDetectionCanBeDisabled(): void
    {
        $this->detectNeverReadProperties = false;
        $this->analyse([__DIR__ . '/data/other/member-types.php'], [
            ['Unused MemberTypes\Clazz::CONSTANT', 7],
            ['Unused MemberTypes\MyEnum::EnumCase', 25],
            ['Unused MemberTypes\Clazz::method', 10],
            ['Property MemberTypes\Address::$address is never written', 31],
            ['Property MemberTypes\Address::$country is never written', 37],
            ['Property MemberTypes\Address::$zip is never written', 38],
        ]);
    }

    public function testPropertyWriteDetectionCanBeDisabled(): void
    {
        $this->detectNeverWrittenProperties = false;
        $this->analyse([__DIR__ . '/data/other/member-types.php'], [
            ['Unused MemberTypes\Clazz::CONSTANT', 7],
            ['Unused MemberTypes\MyEnum::EnumCase', 25],
            ['Unused MemberTypes\Clazz::method', 10],
            ['Property MemberTypes\Address::$zip is never read', 38],
        ]);
    }

    /**
     * @param string|non-empty-list<string> $files
     */
    #[DataProvider('provideProviders')]
    public function testProvidersCanBeDisabled(
        $files,
        bool $requirementsMet,
    ): void
    {
        if (!$requirementsMet) {
            self::markTestSkipped('Requirements not met');
        }

        $filesArray = is_array($files) ? $files : [$files];

        $errorsWithEnabledProviders = $this->gatherAnalyserErrors($filesArray);
        $this->providersEnabled = false;
        $this->resetInternalAnalyser();
        $errorsWithDisabledProviders = $this->gatherAnalyserErrors($filesArray);

        $stringify = static function (Error $error): string {
            return ($error->getLine() ?? -1) . ': ' . $error->getMessage();
        };
        $errorsWithEnabledProvidersString = implode("\n  ", array_map($stringify, $errorsWithEnabledProviders));
        $errorsWithDisabledProvidersString = implode("\n  ", array_map($stringify, $errorsWithDisabledProviders));

        self::assertTrue(
            count($errorsWithEnabledProviders) < count($errorsWithDisabledProviders),
            "It was expected that when a provider is disabled, more dead stuff will arise\n\n" .
            "Found issues with enabled providers:\n  $errorsWithEnabledProvidersString\n" .
            "Found issues with disabled providers:\n  $errorsWithDisabledProvidersString\n",
        );
    }

    public static function provideProviders(): Generator
    {
        foreach (self::provideFiles() as $name => $args) {
            if (str_contains($name, 'provider')) {
                yield $name => [
                    $args[0],
                    $args[1] ?? true,
                ];
            }
        }
    }

    private function getOutputMock(string &$actualOutput): Output
    {
        $output = $this->createMock(Output::class);
        $output->expects(self::atLeastOnce())
            ->method('isDebug')
            ->willReturn(true);
        $output->expects(self::any())
            ->method('writeFormatted')
            ->willReturnCallback(
                static function (string $message) use (&$actualOutput): void {
                    $actualOutput .= $message;
                },
            );
        $output->expects(self::any())
            ->method('writeLineFormatted')
            ->willReturnCallback(
                static function (string $message) use (&$actualOutput): void {
                    $actualOutput .= $message . "\n";
                },
            );
        return $output;
    }

    #[DataProvider('provideAutoRemoveFiles')]
    public function testAutoRemove(string $file): void
    {
        $writtenOutput = '';

        $output = $this->createOutput();
        $output->expects(self::atLeastOnce())
            ->method('writeLineFormatted')
            ->willReturnCallback(static function (string $message) use (&$writtenOutput): void {
                $writtenOutput .= $message . "\n";
            });

        $fileSystem = $this->createMock(FileSystem::class);
        $fileSystem->expects(self::once())
            ->method('read')
            ->willReturnCallback(
                static function (string $file): string {
                    self::assertFileExists($file);
                    return file_get_contents($file); // @phpstan-ignore return.type
                },
            );
        $fileSystem->expects(self::once())
            ->method('write')
            ->willReturnCallback(
                function (string $file, string $content): void {
                    $expectedFile = $this->getAutoremoveTransformedFilePath($file);
                    self::assertFileExists($expectedFile);

                    $expectedNewCode = file_get_contents($expectedFile);
                    self::assertSame($expectedNewCode, $content);
                },
            );

        $analyserErrors = $this->gatherAnalyserErrors([$file]);

        $formatter = new RemoveDeadCodeFormatter($fileSystem, $this->createOutputEnhancer());
        $formatter->formatErrors($this->createAnalysisResult($analyserErrors), $output);

        $expectedOutputFile = $this->getAutoremoveOutputFilePath($file);
        self::assertFileExists($expectedOutputFile);
        self::assertSame(file_get_contents($expectedOutputFile), $this->trimFgColors($writtenOutput), "Output does not match expected: $expectedOutputFile");
    }

    public function testDeprecatedFilterOutUnmatchedInlineIgnoresFormatterPassesErrorsThrough(): void
    {
        $analysisResult = $this->createAnalysisResult([]);
        $output = $this->createOutput();

        $wrappedFormatter = $this->createMock(ErrorFormatter::class);
        $wrappedFormatter->expects(self::once())
            ->method('formatErrors')
            ->with(self::identicalTo($analysisResult), self::identicalTo($output))
            ->willReturn(1);

        $container = $this->createMock(Container::class);
        $container->expects(self::once())
            ->method('getService')
            ->with('errorFormatter.table')
            ->willReturn($wrappedFormatter);

        $formatter = new FilterOutUnmatchedInlineIgnoresFormatter($container, 'table');

        $unusedDiagnoseOutput = $this->createOutput();
        $unusedDiagnoseOutput->expects(self::never())->method('writeLineFormatted');
        $formatter->print($unusedDiagnoseOutput);

        self::assertSame(1, $formatter->formatErrors($analysisResult, $output));

        $writtenDiagnoseOutput = '';
        $diagnoseOutput = $this->createOutput();
        $diagnoseOutput->method('writeLineFormatted')
            ->willReturnCallback(static function (string $line) use (&$writtenDiagnoseOutput): void {
                $writtenDiagnoseOutput .= $line . "\n";
            });
        $formatter->print($diagnoseOutput);

        self::assertStringContainsString("Error format 'filterOutUnmatchedInlineIgnoresDuringPartialAnalysis' is deprecated", $writtenDiagnoseOutput);
        self::assertStringContainsString("Use the 'table' error format directly.", $writtenDiagnoseOutput);
    }

    /**
     * @param list<Error> $errors
     */
    private function createAnalysisResult(array $errors): AnalysisResult
    {
        return new AnalysisResult($errors, [], [], [], [], false, null, false, 0, false, []); // @phpstan-ignore phpstanApi.constructor
    }

    /**
     * @return Output&MockObject
     */
    private function createOutput(): Output
    {
        return $this->createMock(Output::class);
    }

    /**
     * @param string|list<string> $files
     * @param list<array{0: string, 1: int, 2?: string|null}> $expectedErrors
     */
    #[DataProvider('provideGroupingFiles')]
    public function testGrouping(
        $files,
        array $expectedErrors,
    ): void
    {
        $this->unwrapGroupedErrors = false;

        $this->analyse(is_array($files) ? $files : [$files], $expectedErrors);
    }

    /**
     * @return Traversable<string, array{0: string|list<string>, 1: list<array{0: string, 1: int, 2?: string|null}>}>
     */
    public static function provideGroupingFiles(): Traversable
    {
        yield 'default' => [
            __DIR__ . '/data/grouping/default.php',
            [
                [
                    'Unused Grouping\Example::UNUSED_CONST',
                    8,
                ],
                [
                    'Unused Grouping\Example::boo',
                    29,
                    "• Thus Grouping\Example::TRANSITIVELY_UNUSED_CONST is transitively unused\n" .
                    "• Thus Grouping\Example::bag is transitively unused\n" .
                    '• Thus Grouping\Example::bar is transitively unused',
                ],
                [
                    'Unused Grouping\Example::foo',
                    23,
                    "• Thus Grouping\Example::TRANSITIVELY_UNUSED_CONST is transitively unused\n" .
                    "• Thus Grouping\Example::bag is transitively unused\n" .
                    '• Thus Grouping\Example::bar is transitively unused',
                ],
                [
                    'Unused Grouping\Example::recur',
                    47,
                ],
                [
                    'Unused Grouping\Example::recur1',
                    54,
                    'Thus Grouping\Example::recur2 is transitively unused',
                ],
            ],
        ];

        yield 'attribute' => [
            __DIR__ . '/data/grouping/attribute.php',
            [
                [
                    'Unused AttributeGrouping\Foo::endpoint',
                    10,
                ],
            ],
        ];

        yield 'closure' => [
            __DIR__ . '/data/grouping/closure.php',
            [
                [
                    'Unused GroupingClosure\ClosureUser::__construct',
                    12,
                    'Thus GroupingClosure\Incriminated::baz is transitively unused',
                ],
            ],
        ];

        yield 'repeated' => [
            __DIR__ . '/data/grouping/repeated.php',
            [
                [
                    'Unused GroupingRepeated\User::__construct',
                    12,
                    'Thus GroupingRepeated\Incriminated::baz is transitively unused',
                ],
            ],
        ];

        yield 'order-1' => [
            [__DIR__ . '/data/grouping/order/one.php', __DIR__ . '/data/grouping/order/two.php'],
            [
                [
                    'Unused GroupingOrder\ClassOne::one',
                    7,
                    'Thus GroupingOrder\ClassTwo::two is transitively unused',
                ],
            ],
        ];

        yield 'order-2' => [
            [__DIR__ . '/data/grouping/order/two.php', __DIR__ . '/data/grouping/order/one.php'],
            [
                [
                    'Unused GroupingOrder\ClassOne::one', // ensure deterministic representative is chosen (even when ClassTwo was analysed first)
                    7,
                    'Thus GroupingOrder\ClassTwo::two is transitively unused',
                ],
            ],
        ];

        yield 'property' => [
            __DIR__ . '/data/grouping/property.php',
            [
                [
                    'Unused GroupingProperty\Writer::__construct',
                    7,
                    "• Thus GroupingProperty\Writer::\$data is transitively never read\n" .
                    '• Thus GroupingProperty\Writer::$data is transitively never written',
                ],
            ],
        ];
    }

    /**
     * @return Traversable<string, array{0: string|non-empty-list<string>, 1?: bool}>
     */
    public static function provideFiles(): Traversable
    {
        // methods
        yield 'method-anonym' => [__DIR__ . '/data/methods/anonym.php'];
        yield 'method-enum' => [__DIR__ . '/data/methods/enum.php'];
        yield 'method-callables' => [__DIR__ . '/data/methods/callables.php'];
        yield 'method-array-callable-dynamic-name' => [__DIR__ . '/data/methods/array-callable-dynamic-name.php'];
        yield 'method-code' => [__DIR__ . '/data/methods/basic.php'];
        yield 'method-case-insensitive' => [__DIR__ . '/data/methods/case-insensitive.php'];
        yield 'method-static-keyword-case' => [__DIR__ . '/data/methods/static-keyword-case.php'];
        yield 'method-ctor' => [__DIR__ . '/data/methods/ctor.php'];
        yield 'method-ctor-interface' => [__DIR__ . '/data/methods/ctor-interface.php'];
        yield 'method-ctor-private' => [__DIR__ . '/data/methods/ctor-private.php'];
        yield 'method-ctor-denied' => [__DIR__ . '/data/methods/ctor-denied.php'];
        yield 'method-ctor-missing' => [__DIR__ . '/data/methods/ctor-missing.php'];
        yield 'method-cycles' => [__DIR__ . '/data/methods/cycles.php'];
        yield 'method-abstract-1' => [__DIR__ . '/data/methods/abstract-1.php'];
        yield 'method-abstract-2' => [__DIR__ . '/data/methods/abstract-2.php'];
        yield 'method-clone' => [__DIR__ . '/data/methods/clone.php'];
        yield 'method-magic' => [__DIR__ . '/data/methods/magic.php'];
        yield 'method-mixed' => [__DIR__ . '/data/methods/mixed/tracked.php'];
        yield 'method-new-in-initializers' => [__DIR__ . '/data/methods/new-in-initializers.php'];
        yield 'method-first-class-callable' => [__DIR__ . '/data/methods/first-class-callable.php'];
        yield 'method-hierarchy-in-vendor' => [__DIR__ . '/data/methods/hierarchy-in-vendor.php'];
        yield 'method-hooks-1' => [__DIR__ . '/data/methods/hooks-1.php'];
        yield 'method-pipe-operator' => [__DIR__ . '/data/methods/pipe-operator.php'];
        yield 'method-overwriting-1' => [__DIR__ . '/data/methods/overwriting-methods-1.php'];
        yield 'method-overwriting-2' => [__DIR__ . '/data/methods/overwriting-methods-2.php'];
        yield 'method-overwriting-3' => [__DIR__ . '/data/methods/overwriting-methods-3.php'];
        yield 'method-overwriting-4' => [__DIR__ . '/data/methods/overwriting-methods-4.php'];
        yield 'method-overwriting-5' => [__DIR__ . '/data/methods/overwriting-methods-5.php'];
        yield 'method-trait-abstract' => [__DIR__ . '/data/methods/traits-abstract-method.php'];
        yield 'method-trait-1' => [__DIR__ . '/data/methods/traits-1.php'];
        yield 'method-trait-2' => [__DIR__ . '/data/methods/traits-2.php'];
        yield 'method-trait-3' => [__DIR__ . '/data/methods/traits-3.php'];
        yield 'method-trait-4' => [__DIR__ . '/data/methods/traits-4.php'];
        yield 'method-trait-5' => [__DIR__ . '/data/methods/traits-5.php'];
        yield 'method-trait-6' => [__DIR__ . '/data/methods/traits-6.php'];
        yield 'method-trait-7' => [__DIR__ . '/data/methods/traits-7.php'];
        yield 'method-trait-8' => [__DIR__ . '/data/methods/traits-8.php'];
        yield 'method-trait-9' => [__DIR__ . '/data/methods/traits-9.php'];
        yield 'method-trait-10' => [__DIR__ . '/data/methods/traits-10.php'];
        yield 'method-trait-11' => [[__DIR__ . '/data/methods/traits-11-a.php', __DIR__ . '/data/methods/traits-11-b.php']];
        yield 'method-trait-12' => [__DIR__ . '/data/methods/traits-12.php'];
        yield 'method-trait-13' => [__DIR__ . '/data/methods/traits-13.php'];
        yield 'method-trait-14' => [__DIR__ . '/data/methods/traits-14.php'];
        yield 'method-trait-15' => [__DIR__ . '/data/methods/traits-15.php'];
        yield 'method-trait-16' => [__DIR__ . '/data/methods/traits-16.php'];
        yield 'method-trait-17' => [__DIR__ . '/data/methods/traits-17.php'];
        yield 'method-trait-18' => [__DIR__ . '/data/methods/traits-18.php'];
        yield 'method-trait-19' => [__DIR__ . '/data/methods/traits-19.php'];
        yield 'method-trait-20' => [__DIR__ . '/data/methods/traits-20.php'];
        yield 'method-trait-21' => [__DIR__ . '/data/methods/traits-21.php'];
        yield 'method-trait-22' => [__DIR__ . '/data/methods/traits-22.php'];
        yield 'method-trait-23' => [__DIR__ . '/data/methods/traits-23.php'];
        yield 'method-trait-24' => [__DIR__ . '/data/methods/traits-24.php'];
        yield 'method-trait-25' => [__DIR__ . '/data/methods/traits-25.php'];
        yield 'method-trait-26' => [__DIR__ . '/data/methods/traits-26.php'];
        yield 'method-trait-27' => [__DIR__ . '/data/methods/traits-27.php'];
        yield 'method-nullsafe' => [__DIR__ . '/data/methods/nullsafe.php'];
        yield 'method-parent-1' => [__DIR__ . '/data/methods/parent-1.php'];
        yield 'method-parent-2' => [__DIR__ . '/data/methods/parent-2.php'];
        yield 'method-indirect-interface' => [__DIR__ . '/data/methods/indirect-interface.php'];
        yield 'method-indirect-interface-2' => [__DIR__ . '/data/methods/indirect-interface-2.php'];
        yield 'method-indirect-interface-3' => [__DIR__ . '/data/methods/indirect-interface-3.php'];
        yield 'method-indirect-interface-4' => [__DIR__ . '/data/methods/indirect-interface-4.php'];
        yield 'method-indirect-interface-5' => [__DIR__ . '/data/methods/indirect-interface-5.php'];
        yield 'method-indirect-interface-6' => [__DIR__ . '/data/methods/indirect-interface-6.php'];
        yield 'method-indirect-interface-7' => [__DIR__ . '/data/methods/indirect-interface-7.php'];
        yield 'method-indirect-interface-8' => [__DIR__ . '/data/methods/indirect-interface-8.php'];
        yield 'method-indirect-interface-9' => [__DIR__ . '/data/methods/indirect-interface-9.php'];
        yield 'method-parent-call-1' => [__DIR__ . '/data/methods/parent-call-1.php'];
        yield 'method-parent-call-2' => [__DIR__ . '/data/methods/parent-call-2.php'];
        yield 'method-parent-call-3' => [__DIR__ . '/data/methods/parent-call-3.php'];
        yield 'method-parent-call-4' => [__DIR__ . '/data/methods/parent-call-4.php'];
        yield 'method-parent-call-5' => [__DIR__ . '/data/methods/parent-call-5.php'];
        yield 'method-parent-call-6' => [__DIR__ . '/data/methods/parent-call-6.php'];
        yield 'method-soft-final' => [__DIR__ . '/data/methods/soft-final.php'];
        yield 'method-attribute' => [__DIR__ . '/data/methods/attribute.php'];
        yield 'method-dynamic-method' => [__DIR__ . '/data/methods/dynamic-method.php'];
        yield 'method-call-on-class-string' => [__DIR__ . '/data/methods/class-string.php'];
        yield 'method-array-map-1' => [__DIR__ . '/data/methods/array-map-1.php'];
        yield 'method-unknown-class' => [__DIR__ . '/data/methods/unknown-class.php'];

        // providers
        yield 'provider-custom' => [__DIR__ . '/data/providers/custom.php'];
        yield 'provider-vendor' => [__DIR__ . '/data/providers/vendor.php'];
        yield 'provider-reflection' => [__DIR__ . '/data/providers/reflection.php'];
        yield 'provider-reflection-enums' => [__DIR__ . '/data/providers/reflection-enums.php'];
        yield 'provider-reflection-no-t' => [__DIR__ . '/data/providers/reflection-no-generics.php'];
        yield 'provider-reflection-properties' => [__DIR__ . '/data/providers/reflection-properties.php'];
        yield 'provider-symfony' => [__DIR__ . '/data/providers/symfony.php'];
        yield 'provider-symfony-6.3' => [__DIR__ . '/data/providers/symfony-gte63.php', self::requiresPackage('symfony/dependency-injection', '>= 6.3')];
        yield 'provider-symfony-7.1' => [__DIR__ . '/data/providers/symfony-gte71.php', self::requiresPackage('symfony/dependency-injection', '>= 7.1')];
        yield 'provider-symfony-callback-closure' => [__DIR__ . '/data/providers/symfony-callback-closure.php'];
        yield 'provider-symfony-autoconfigure-closure' => [__DIR__ . '/data/providers/symfony-autoconfigure-closure.php', self::requiresPackage('symfony/dependency-injection', '>= 6.3')];
        yield 'provider-symfony-listener-heuristic' => [__DIR__ . '/data/providers/symfony-listener-heuristic.php'];
        yield 'provider-symfony-map-payload' => [__DIR__ . '/data/providers/symfony-map-payload.php', self::requiresPackage('symfony/http-kernel', '>= 6.3')];
        yield 'provider-symfony-map-payload-type' => [__DIR__ . '/data/providers/symfony-map-payload-type.php', self::requiresPackage('symfony/http-kernel', '>= 7.1')];
        yield 'provider-symfony-scheduler' => [__DIR__ . '/data/providers/symfony-scheduler.php', self::requiresPackage('symfony/scheduler', '>= 6.3')];
        yield 'provider-symfony-scheduler-6.4' => [__DIR__ . '/data/providers/symfony-scheduler-gte64.php', self::requiresPackage('symfony/scheduler', '>= 6.4')];
        yield 'provider-symfony-ux' => [__DIR__ . '/data/providers/symfony-ux.php', self::requiresPackage('symfony/ux-live-component', '>= 2.0')];
        yield 'provider-symfony-ux-closure' => [__DIR__ . '/data/providers/symfony-ux-closure.php', self::requiresPackage('symfony/ux-live-component', '>= 2.0')];
        yield 'provider-symfony-form' => [__DIR__ . '/data/providers/symfony-form.php', self::requiresPackage('symfony/form', '>= 5.4')];
        yield 'provider-twig' => [__DIR__ . '/data/providers/twig.php'];
        yield 'provider-twig-template' => [__DIR__ . '/data/providers/twig-template.php'];
        yield 'provider-phpunit' => [__DIR__ . '/data/providers/phpunit.php'];
        yield 'provider-phpbench' => [__DIR__ . '/data/providers/phpbench.php'];
        yield 'provider-behat' => [__DIR__ . '/data/providers/behat.php'];
        yield 'provider-doctrine' => [__DIR__ . '/data/providers/doctrine.php'];
        yield 'provider-doctrine-autoconfigure-tag-closure' => [__DIR__ . '/data/providers/doctrine-autoconfigure-tag-closure.php'];
        yield 'provider-doctrine-dql' => [__DIR__ . '/data/providers/doctrine-dql.php'];
        yield 'provider-doctrine-dql-nested' => [__DIR__ . '/data/providers/doctrine-dql-nested.php', self::requiresPackage('doctrine/orm', '>= 3.3')];
        yield 'provider-phpstan' => [__DIR__ . '/data/providers/phpstan.php'];
        yield 'provider-phpat' => [__DIR__ . '/data/providers/phpat.php'];
        yield 'provider-eloquent' => [__DIR__ . '/data/providers/eloquent.php'];
        yield 'provider-laravel' => [__DIR__ . '/data/providers/laravel.php'];
        yield 'provider-laravel-test-lifecycle' => [__DIR__ . '/data/providers/laravel-test-lifecycle.php'];
        yield 'provider-blade' => [__DIR__ . '/data/providers/blade.php'];
        yield 'provider-nette' => [__DIR__ . '/data/providers/nette.php'];
        yield 'provider-nette-container' => [__DIR__ . '/data/providers/nette-container.php'];
        yield 'provider-nette-tester' => [__DIR__ . '/data/providers/nette-tester.php'];
        yield 'provider-latte' => [__DIR__ . '/data/providers/latte.php'];
        yield 'provider-apiphpdoc' => [__DIR__ . '/data/providers/api-phpdoc.php'];
        yield 'provider-composer' => [__DIR__ . '/data/providers/composer.php'];
        yield 'provider-enum' => [__DIR__ . '/data/providers/enum.php'];
        yield 'provider-enum-hooks' => [__DIR__ . '/data/providers/enum-hooks.php'];
        yield 'provider-builtin' => [__DIR__ . '/data/providers/builtin.php'];
        yield 'provider-builtin-global' => [__DIR__ . '/data/providers/builtin-global.php'];
        yield 'provider-stream-wrapper' => [__DIR__ . '/data/providers/stream-wrapper.php'];

        // excluders
        yield 'excluder-tests' => [[__DIR__ . '/data/excluders/tests/src/code.php', __DIR__ . '/data/excluders/tests/tests/code.php']];
        yield 'excluder-mixed' => [__DIR__ . '/data/excluders/mixed/code.php'];

        // constants
        yield 'const-basic' => [__DIR__ . '/data/constants/basic.php'];
        yield 'const-static-keyword-case' => [__DIR__ . '/data/constants/static-keyword-case.php'];
        yield 'const-function' => [__DIR__ . '/data/constants/constant-function.php'];
        yield 'const-descendant-1' => [__DIR__ . '/data/constants/descendant-1.php'];
        yield 'const-descendant-2' => [__DIR__ . '/data/constants/descendant-2.php'];
        yield 'const-descendant-3' => [__DIR__ . '/data/constants/descendant-3.php'];
        yield 'const-descendant-4' => [__DIR__ . '/data/constants/descendant-4.php'];
        yield 'const-dynamic' => [__DIR__ . '/data/constants/dynamic.php'];
        yield 'const-expr' => [__DIR__ . '/data/constants/expr.php'];
        yield 'const-phpdoc' => [__DIR__ . '/data/constants/phpdoc.php'];
        yield 'const-magic' => [__DIR__ . '/data/constants/magic.php'];
        yield 'const-mixed' => [__DIR__ . '/data/constants/mixed/tracked.php'];
        yield 'const-soft-final' => [__DIR__ . '/data/constants/soft-final.php'];
        yield 'const-override' => [__DIR__ . '/data/constants/override.php'];
        yield 'const-traits-1' => [__DIR__ . '/data/constants/traits-1.php'];
        yield 'const-traits-2' => [__DIR__ . '/data/constants/traits-2.php'];
        yield 'const-traits-3' => [__DIR__ . '/data/constants/traits-3.php'];
        yield 'const-traits-5' => [__DIR__ . '/data/constants/traits-5.php'];
        yield 'const-traits-6' => [__DIR__ . '/data/constants/traits-6.php'];
        yield 'const-traits-7' => [__DIR__ . '/data/constants/traits-7.php'];
        yield 'const-traits-9' => [__DIR__ . '/data/constants/traits-9.php'];
        yield 'const-traits-10' => [__DIR__ . '/data/constants/traits-10.php'];
        yield 'const-traits-11' => [[__DIR__ . '/data/constants/traits-11-a.php', __DIR__ . '/data/constants/traits-11-b.php']];
        yield 'const-traits-13' => [__DIR__ . '/data/constants/traits-13.php'];
        yield 'const-traits-14' => [__DIR__ . '/data/constants/traits-14.php'];
        yield 'const-traits-21' => [__DIR__ . '/data/constants/traits-21.php'];
        yield 'const-traits-23' => [__DIR__ . '/data/constants/traits-23.php'];

        // enums
        yield 'enum-basic' => [__DIR__ . '/data/enums/basic.php'];
        yield 'enum-mixed' => [__DIR__ . '/data/enums/mixed.php'];

        // properties
        yield 'property-basic' => [__DIR__ . '/data/properties/basic.php'];
        yield 'property-static-keyword-case' => [__DIR__ . '/data/properties/static-keyword-case.php'];
        yield 'property-static' => [__DIR__ . '/data/properties/static.php'];
        yield 'property-traits' => [__DIR__ . '/data/properties/traits.php'];
        yield 'property-dynamic' => [__DIR__ . '/data/properties/dynamic.php'];
        yield 'property-promoted' => [__DIR__ . '/data/properties/promoted.php'];
        yield 'property-promoted-hook' => [__DIR__ . '/data/properties/promoted-hook.php'];
        yield 'property-promoted-parent' => [__DIR__ . '/data/properties/promoted-parent.php'];
        yield 'property-promoted-parent-2' => [__DIR__ . '/data/properties/promoted-parent-2.php'];
        yield 'property-hooks-1' => [__DIR__ . '/data/properties/hooks-1.php'];
        yield 'property-hooks-2' => [__DIR__ . '/data/properties/hooks-2.php'];
        yield 'property-hooks-3' => [__DIR__ . '/data/properties/hooks-3.php'];
        yield 'property-hooks-4' => [__DIR__ . '/data/properties/hooks-4.php'];
        yield 'property-hooks-5' => [__DIR__ . '/data/properties/hooks-5.php'];
        yield 'property-hooks-6' => [__DIR__ . '/data/properties/hooks-6.php'];
        yield 'property-hooks-7' => [__DIR__ . '/data/properties/hooks-7.php'];
        yield 'property-hooks-8' => [__DIR__ . '/data/properties/hooks-8.php'];
        yield 'property-hooks-9' => [__DIR__ . '/data/properties/hooks-9.php'];
        yield 'property-hooks-10' => [__DIR__ . '/data/properties/hooks-10.php'];
        yield 'property-hooks-11' => [__DIR__ . '/data/properties/hooks-11.php'];
        yield 'property-hooks-12' => [__DIR__ . '/data/properties/hooks-12.php'];
        yield 'property-hooks-13' => [__DIR__ . '/data/properties/hooks-13.php'];
        yield 'property-hooks-14' => [__DIR__ . '/data/properties/hooks-14.php'];
        yield 'property-hooks-15' => [__DIR__ . '/data/properties/hooks-15.php'];
        yield 'property-hooks-16' => [__DIR__ . '/data/properties/hooks-16.php'];
        yield 'property-hooks-17' => [__DIR__ . '/data/properties/hooks-17.php'];
        yield 'property-overridden-1' => [__DIR__ . '/data/properties/overridden-1.php'];
        yield 'property-overridden-2' => [__DIR__ . '/data/properties/overridden-2.php'];
        yield 'property-nullsafe' => [__DIR__ . '/data/properties/nullsafe.php'];
        yield 'property-attribute' => [__DIR__ . '/data/properties/attribute.php'];
        yield 'property-write-array' => [__DIR__ . '/data/properties/write-array.php'];
        yield 'property-write-multi' => [__DIR__ . '/data/properties/write-multi.php'];
        yield 'property-write-multi-nested' => [__DIR__ . '/data/properties/write-multi-nested.php'];
        yield 'property-write-coalesce' => [__DIR__ . '/data/properties/write-coalesce.php'];
        yield 'property-write-inc-dec' => [__DIR__ . '/data/properties/write-inc-dec.php'];
        yield 'property-write-ref' => [__DIR__ . '/data/properties/write-ref.php'];
        yield 'property-write-foreach' => [__DIR__ . '/data/properties/write-foreach.php'];
        yield 'property-native-reads' => [__DIR__ . '/data/properties/native-reads.php'];
        yield 'property-mixed' => [__DIR__ . '/data/properties/mixed/tracked.php'];

        // mixed member
        yield 'mixed-member-enum' => [__DIR__ . '/data/mixed-member/enum.php'];
        yield 'mixed-member-full-method' => [__DIR__ . '/data/mixed-member/full-mixed-method.php'];
        yield 'mixed-member-full-const' => [__DIR__ . '/data/mixed-member/full-mixed-const.php'];
        yield 'mixed-member-full-prop' => [__DIR__ . '/data/mixed-member/full-mixed-property.php'];
        yield 'mixed-member-indirect-2' => [__DIR__ . '/data/mixed-member/indirect-interface-2.php'];
        yield 'mixed-member-indirect-4' => [__DIR__ . '/data/mixed-member/indirect-interface-4.php'];
        yield 'mixed-member-indirect-5' => [__DIR__ . '/data/mixed-member/indirect-interface-5.php'];
        yield 'mixed-member-indirect-6' => [__DIR__ . '/data/mixed-member/indirect-interface-6.php'];
        yield 'mixed-member-indirect-7' => [__DIR__ . '/data/mixed-member/indirect-interface-7.php'];
        yield 'mixed-member-indirect-8' => [__DIR__ . '/data/mixed-member/indirect-interface-8.php'];
        yield 'mixed-member-indirect-9' => [__DIR__ . '/data/mixed-member/indirect-interface-9.php'];
        yield 'mixed-member-overwriting-1' => [__DIR__ . '/data/mixed-member/overwriting-methods-1.php'];
        yield 'mixed-member-overwriting-2' => [__DIR__ . '/data/mixed-member/overwriting-methods-2.php'];
        yield 'mixed-member-overwriting-3' => [__DIR__ . '/data/mixed-member/overwriting-methods-3.php'];
        yield 'mixed-member-overwriting-4' => [__DIR__ . '/data/mixed-member/overwriting-methods-4.php'];
        yield 'mixed-member-overwriting-5' => [__DIR__ . '/data/mixed-member/overwriting-methods-5.php'];
        yield 'mixed-member-hierarchy-1' => [__DIR__ . '/data/mixed-member/hierarchy-1.php'];
        yield 'mixed-member-hierarchy-2' => [__DIR__ . '/data/mixed-member/hierarchy-2.php'];
        yield 'mixed-member-method-trait-1' => [__DIR__ . '/data/mixed-member/traits-1.php'];
        yield 'mixed-member-method-trait-2' => [__DIR__ . '/data/mixed-member/traits-2.php'];
        yield 'mixed-member-method-trait-3' => [__DIR__ . '/data/mixed-member/traits-3.php'];
        yield 'mixed-member-method-trait-5' => [__DIR__ . '/data/mixed-member/traits-5.php'];
        yield 'mixed-member-method-trait-6' => [__DIR__ . '/data/mixed-member/traits-6.php'];
        yield 'mixed-member-method-trait-7' => [__DIR__ . '/data/mixed-member/traits-7.php'];
        yield 'mixed-member-method-trait-8' => [__DIR__ . '/data/mixed-member/traits-8.php'];
        yield 'mixed-member-method-trait-9' => [__DIR__ . '/data/mixed-member/traits-9.php'];
        yield 'mixed-member-method-trait-10' => [__DIR__ . '/data/mixed-member/traits-10.php'];
        yield 'mixed-member-method-trait-12' => [__DIR__ . '/data/mixed-member/traits-12.php'];
        yield 'mixed-member-method-trait-14' => [__DIR__ . '/data/mixed-member/traits-14.php'];
        yield 'mixed-member-method-trait-15' => [__DIR__ . '/data/mixed-member/traits-15.php'];
        yield 'mixed-member-method-trait-16' => [__DIR__ . '/data/mixed-member/traits-16.php'];
        yield 'mixed-member-method-trait-17' => [__DIR__ . '/data/mixed-member/traits-17.php'];
        yield 'mixed-member-method-trait-18' => [__DIR__ . '/data/mixed-member/traits-18.php'];
        yield 'mixed-member-method-trait-19' => [__DIR__ . '/data/mixed-member/traits-19.php'];
        yield 'mixed-member-method-trait-20' => [__DIR__ . '/data/mixed-member/traits-20.php'];
        yield 'mixed-member-method-trait-21' => [__DIR__ . '/data/mixed-member/traits-21.php'];
        yield 'mixed-member-method-trait-22' => [__DIR__ . '/data/mixed-member/traits-22.php'];
        yield 'mixed-member-method-trait-23' => [__DIR__ . '/data/mixed-member/traits-23.php'];
        yield 'mixed-member-method-trait-25' => [__DIR__ . '/data/mixed-member/traits-25.php'];
        yield 'mixed-member-const-traits-1' => [__DIR__ . '/data/mixed-member/traits-const-1.php'];
        yield 'mixed-member-const-traits-2' => [__DIR__ . '/data/mixed-member/traits-const-2.php'];
        yield 'mixed-member-const-traits-3' => [__DIR__ . '/data/mixed-member/traits-const-3.php'];
        yield 'mixed-member-const-traits-5' => [__DIR__ . '/data/mixed-member/traits-const-5.php'];
        yield 'mixed-member-const-traits-7' => [__DIR__ . '/data/mixed-member/traits-const-7.php'];
        yield 'mixed-member-const-traits-9' => [__DIR__ . '/data/mixed-member/traits-const-9.php'];
        yield 'mixed-member-const-traits-10' => [__DIR__ . '/data/mixed-member/traits-const-10.php'];
        yield 'mixed-member-const-traits-14' => [__DIR__ . '/data/mixed-member/traits-const-14.php'];
        yield 'mixed-member-const-traits-21' => [__DIR__ . '/data/mixed-member/traits-const-21.php'];
        yield 'mixed-member-prop-traits-1' => [__DIR__ . '/data/mixed-member/traits-prop-1.php'];
        yield 'mixed-member-prop-traits-2' => [__DIR__ . '/data/mixed-member/traits-prop-2.php'];
        yield 'mixed-member-prop-traits-3' => [__DIR__ . '/data/mixed-member/traits-prop-3.php'];
        yield 'mixed-member-prop-traits-5' => [__DIR__ . '/data/mixed-member/traits-prop-5.php'];
        yield 'mixed-member-prop-traits-7' => [__DIR__ . '/data/mixed-member/traits-prop-7.php'];
        yield 'mixed-member-prop-traits-9' => [__DIR__ . '/data/mixed-member/traits-prop-9.php'];
        yield 'mixed-member-prop-traits-10' => [__DIR__ . '/data/mixed-member/traits-prop-10.php'];
        yield 'mixed-member-prop-traits-14' => [__DIR__ . '/data/mixed-member/traits-prop-14.php'];
        yield 'mixed-member-prop-traits-21' => [__DIR__ . '/data/mixed-member/traits-prop-21.php'];

        // other
        yield 'report-lines' => [__DIR__ . '/data/other/report-lines.php'];
        yield 'identifiers' => [__DIR__ . '/data/other/error-identifiers.php'];
        yield 'member-types' => [__DIR__ . '/data/other/member-types.php'];
    }

    /**
     * @return Traversable<string, array{0: string}>
     */
    public static function provideAutoRemoveFiles(): Traversable
    {
        yield 'sample' => [__DIR__ . '/data/removing/sample.php'];
        yield 'no-namespace' => [__DIR__ . '/data/removing/no-namespace.php'];
        yield 'properties' => [__DIR__ . '/data/removing/properties.php'];
        yield 'promoted-properties' => [__DIR__ . '/data/removing/promoted-properties.php'];
        yield 'anonymous-class' => [__DIR__ . '/data/removing/anonymous-class.php'];
        yield 'global-constant' => [__DIR__ . '/data/removing/global-constant.php'];
        yield 'mixed-namespaces' => [__DIR__ . '/data/removing/mixed-namespaces.php'];
        yield 'property-group' => [__DIR__ . '/data/removing/property-group.php'];
    }

    private function getAutoremoveTransformedFilePath(string $file): string
    {
        return str_replace('.php', '.transformed.php', $file);
    }

    private function getAutoremoveOutputFilePath(string $file): string
    {
        return str_replace('.php', '.output.txt', $file);
    }

    /**
     * @return list<MemberUsageProvider>
     */
    private function getMemberUsageProviders(): array
    {
        $templateViewDataTraverser = new TemplateViewDataTraverser(
            self::createReflectionProvider(),
            [
                __DIR__ . '/data/providers/twig-template.php',
                __DIR__ . '/data/providers/blade.php',
                __DIR__ . '/data/providers/symfony-ux.php',
                __DIR__ . '/data/providers/latte.php',
            ],
        );

        $provides = [
            new ReflectionUsageProvider(
                $this->providersEnabled,
            ),
            new VendorUsageProvider(
                $this->providersEnabled,
            ),
            new BuiltinUsageProvider(
                $this->providersEnabled,
            ),
            new PhpUnitUsageProvider(
                $this->providersEnabled,
                self::getContainer()->getByType(PhpDocParser::class),
                self::getContainer()->getByType(Lexer::class),
            ),
            new PhpBenchUsageProvider(
                $this->providersEnabled,
                self::getContainer()->getByType(PhpDocParser::class),
                self::getContainer()->getByType(Lexer::class),
            ),
            new BehatUsageProvider(
                $this->providersEnabled,
            ),
            new DoctrineUsageProvider(
                $this->providersEnabled,
                self::getContainer()->getByType(ObjectMetadataResolver::class),
            ),
            new PhpStanUsageProvider(
                $this->providersEnabled,
                $this->createPhpStanContainerMock(),
            ),
            new PhpatUsageProvider(
                $this->providersEnabled,
                $this->createPhpStanContainerMock(),
            ),
            new EloquentUsageProvider(
                $this->providersEnabled,
            ),
            new LaravelUsageProvider(
                self::getContainer()->getByType(ReflectionProvider::class),
                $this->providersEnabled,
            ),
            new LaravelTestLifecycleUsageProvider(
                $this->providersEnabled,
            ),
            new BladeUsageProvider(
                self::createReflectionProvider(),
                $templateViewDataTraverser,
                $this->providersEnabled,
                false,
            ),
            new NetteTesterUsageProvider(
                $this->providersEnabled,
            ),
            new NetteUsageProvider(
                self::getContainer()->getByType(ReflectionProvider::class),
                $this->providersEnabled,
                [__DIR__ . '/data/providers/nette/services.neon'],
            ),
            new LatteUsageProvider(
                self::createReflectionProvider(),
                $templateViewDataTraverser,
                $this->providersEnabled,
            ),
            new StreamWrapperUsageProvider(
                $this->providersEnabled,
            ),
            new ComposerUsageProvider(
                self::getContainer()->getByType(ReflectionProvider::class),
                new ComposerIntrospector(),
                $this->providersEnabled,
                __DIR__ . '/data/providers/composer/composer.json',
            ),
            new SymfonyUsageProvider(
                $this->createContainerMockWithSymfonyConfig(),
                self::getContainer()->getByType(ReflectionProvider::class),
                new ComposerIntrospector(),
                $templateViewDataTraverser,
                $this->providersEnabled,
                __DIR__ . '/data/providers/symfony/',
                [],
            ),
            new TwigUsageProvider(
                self::createReflectionProvider(),
                $templateViewDataTraverser,
                $this->providersEnabled,
            ),
            new ApiPhpDocUsageProvider(
                self::createReflectionProvider(),
                $this->providersEnabled,
                [__DIR__],
            ),
            new EnumUsageProvider(
                $this->providersEnabled,
            ),
        ];

        if ($this->providersEnabled) {
            $provides[] = new class extends ReflectionBasedMemberUsageProvider {

                public function shouldMarkMethodAsUsed(ReflectionMethod $method): ?VirtualUsageData
                {
                    return str_starts_with($method->getDeclaringClass()->getName(), 'CustomProvider\Methods')
                        ? VirtualUsageData::withNote('test')
                        : null;
                }

                protected function shouldMarkConstantAsUsed(ReflectionClassConstant $constant): ?VirtualUsageData
                {
                    return str_starts_with($constant->getDeclaringClass()->getName(), 'CustomProvider\Constants')
                        ? VirtualUsageData::withNote('test')
                        : null;
                }

                protected function shouldMarkEnumCaseAsUsed(ReflectionEnumUnitCase $enumCase): ?VirtualUsageData
                {
                    return str_starts_with($enumCase->getDeclaringClass()->getName(), 'CustomProvider\EnumCases')
                        ? VirtualUsageData::withNote('test')
                        : null;
                }

                protected function shouldMarkPropertyAsWritten(ReflectionProperty $property): ?VirtualUsageData
                {
                    return str_starts_with($property->getDeclaringClass()->getName(), 'CustomProvider\PropertyWrites')
                        ? VirtualUsageData::withNote('test')
                        : null;
                }

            };
        }

        return $provides;
    }

    /**
     * @return list<MemberUsageExcluder>
     */
    private function getMemberUsageExcluders(): array
    {
        $excluders = [
            new TestsUsageExcluder(
                self::createReflectionProvider(),
                new ComposerIntrospector(),
                true,
                [
                    __DIR__ . '/data/excluders/../excluders/tests/tests', // tests path normalization
                    __DIR__ . '/data/visibility/excluded/tests',
                ],
            ),
            new class implements MemberUsageExcluder
            {

                public function getIdentifier(): string
                {
                    return 'mixedPrefix';
                }

                public function shouldExclude(
                    ClassMemberUsage $usage,
                    Node $node,
                    Scope $scope,
                ): bool
                {
                    $memberName = $usage->getMemberRef()->getMemberName();
                    return $memberName !== null && str_starts_with($memberName, 'mixed');
                }

            },
        ];

        if (!$this->trackMixedAccess) {
            $excluders[] = new MixedUsageExcluder(enabled: true);
        }

        return $excluders;
    }

    private function createOutputEnhancer(): OutputEnhancer
    {
        return new OutputEnhancer(
            new SimpleRelativePathHelper(__DIR__), // @phpstan-ignore phpstanApi.constructor
            $this->editorUrl,
        );
    }

    private function createPhpStanContainerMock(): Container
    {
        $mock = $this->createMock(Container::class);
        $mock->method('findServiceNamesByType')
            ->willReturnCallback(
                static function (string $type): array {
                    if ($type === 'PHPStan\MyRule') {
                        return [''];
                    }

                    return [];
                },
            );
        $mock->method('getServicesByTag')
            ->willReturnCallback(
                static fn (string $tag): array => $tag === 'phpat.test'
                    ? [new RegisteredArchitectureTest()]
                    : [],
            );
        return $mock;
    }

    public function gatherAnalyserErrors(array $files): array
    {
        if (!$this->unwrapGroupedErrors) {
            return parent::gatherAnalyserErrors($files);
        }

        $result = [];
        $errors = parent::gatherAnalyserErrors($files);

        $ruleMock = (new ReflectionClass(DeadCodeRule::class))->newInstanceWithoutConstructor();
        $buildMainErrorMessages = Closure::bind(
            fn (BlackMember $blackMember): string => $this->buildMainErrorMessages($blackMember),
            $ruleMock,
            DeadCodeRule::class,
        );

        if ($buildMainErrorMessages === null) {
            throw new LogicException('Failed to bind closure to ' . DeadCodeRule::class);
        }

        foreach ($errors as $error) {
            $result[] = $error;

            if ($this->isTooWideVisibilityError($error)) {
                continue;
            }

            /** @var list<array{blackMember: BlackMember, transitive: bool}> $metadata */
            $metadata = $error->getMetadata();

            foreach ($metadata as ['blackMember' => $blackMember, 'transitive' => $transitive]) {
                if (!$transitive) {
                    continue;
                }

                // @phpstan-ignore phpstanApi.constructor
                $result[] = new Error(
                    $buildMainErrorMessages($blackMember),
                    $blackMember->getFile(),
                    $blackMember->getLine(),
                    true,
                    null,
                    null,
                    null,
                    null,
                    null,
                    $error->getIdentifier(),
                );
            }
        }

        return $result;
    }

    private function createContainerMockWithSymfonyConfig(): Container
    {
        $mock = $this->createMock(Container::class);

        $mock->expects(self::once())
            ->method('getParameter')
            ->willReturn(['containerXmlPath' => __DIR__ . '/data/providers/symfony/services.xml']);

        return $mock;
    }

    private static function requiresPackage(
        string $package,
        string $constraint,
    ): bool
    {
        return InstalledVersions::satisfies(new VersionParser(), $package, $constraint);
    }

    private function trimFgColors(string $output): string
    {
        $replaced = preg_replace(
            '/<fg=[a-z]+>(.*?)<\/>/',
            '$1',
            $output,
        );

        if ($replaced === null) {
            throw new LogicException('Failed to trim colors');
        }

        return $replaced;
    }

    /**
     * @param list<Error> $actualErrors
     * @return list<string>
     */
    protected function processActualErrors(array $actualErrors): array
    {
        foreach ($actualErrors as $error) {
            self::assertNotNull($error->getIdentifier(), "Missing error identifier for error: {$error->getMessage()}");
            self::assertStringStartsWith('shipmonk.', $error->getIdentifier(), "Unexpected error identifier for: {$error->getMessage()}");
        }

        return parent::processActualErrors($actualErrors);
    }

    /**
     * Allows secondary analysis within same testcase with different setup
     */
    private function resetInternalAnalyser(): void
    {
        $this->rule = null;

        $resetAnalyser = Closure::bind(function (): void {
            $this->analyser = null;
        }, $this, OriginalRuleTestCase::class);

        if ($resetAnalyser === null) {
            throw new LogicException('Failed to bind closure to ' . OriginalRuleTestCase::class);
        }

        $resetAnalyser();
    }

    /**
     * @return string[]
     */
    public static function getAdditionalConfigFiles(): array
    {
        return array_merge(
            parent::getAdditionalConfigFiles(),
            [
                __DIR__ . '/data/visitors.neon',
                __DIR__ . '/data/providers/doctrine/phpstan-doctrine.neon',
            ],
        );
    }

}
