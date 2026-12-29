<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Rule;

use PhpParser\Node;
use PHPStan\Collectors\Collector;
use PHPStan\Command\AnalysisResult;
use PHPStan\Command\Output;
use PHPStan\DependencyInjection\Container;
use PHPStan\File\SimpleRelativePathHelper;
use PHPStan\Type\FileTypeMapper;
use PHPUnit\Framework\Attributes\DataProvider;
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
use ShipMonk\PHPStan\DeadCode\Excluder\TestsUsageExcluder;
use ShipMonk\PHPStan\DeadCode\Formatter\ChangeVisibilityFormatter;
use ShipMonk\PHPStan\DeadCode\Hierarchy\ClassHierarchy;
use ShipMonk\PHPStan\DeadCode\Output\OutputEnhancer;
use ShipMonk\PHPStan\DeadCode\Provider\ApiPhpDocUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\BuiltinUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\EnumUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\ReflectionUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VendorUsageProvider;
use ShipMonk\PHPStan\DeadCode\Transformer\ChangeVisibilityTransformer;
use ShipMonk\PHPStan\DeadCode\Transformer\FileSystem;
use ShipMonk\PHPStan\DeadCode\Visibility\UselessVisibilityAnalyser;
use ShipMonk\PHPStanDev\RuleTestCase as ShipMonkRuleTestCase;
use function array_merge;
use function basename;
use function exec;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function implode;
use function preg_match;
use function str_starts_with;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;
use function var_export;
use const PHP_BINARY;

/**
 * @extends ShipMonkRuleTestCase<DeadCodeRule>
 */
final class UselessVisibilityRuleTest extends ShipMonkRuleTestCase
{

    private bool $detectDead = false;

    private bool $providersEnabled = true;

    private ?DeadCodeRule $rule = null;

    private ?UsageCacheStorage $usageCacheStorage = null;

    protected function getRule(): DeadCodeRule
    {
        if ($this->rule === null) {
            $container = $this->createMock(Container::class);
            $container->method('getParameter')->willReturn(['debug' => ['usagesOf' => []]]);
            $classHierarchy = new ClassHierarchy();

            $this->rule = new DeadCodeRule(
                new DebugUsagePrinter(
                    $container,
                    new OutputEnhancer(new SimpleRelativePathHelper(__DIR__), null), // @phpstan-ignore phpstanApi.constructor
                    self::createReflectionProvider(),
                    ['enabled' => false, 'deduplicateAcrossViews' => false],
                ),
                $this->getUsageCacheStorage(),
                $classHierarchy,
                new UselessVisibilityAnalyser($classHierarchy, self::createReflectionProvider(), true, true, true),
                $this->detectDead,
                $this->detectDead,
                $this->detectDead,
                $this->detectDead,
                $this->detectDead,
                false,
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
        $excluders = [
            new TestsUsageExcluder($reflectionProvider, new ComposerIntrospector(), true, [__DIR__ . '/data/visibility/excluded/tests']),
        ];
        $providers = [
            new ReflectionUsageProvider($this->providersEnabled),
            new VendorUsageProvider($this->providersEnabled),
            new BuiltinUsageProvider($this->providersEnabled),
            new ApiPhpDocUsageProvider($reflectionProvider, $this->providersEnabled, [__DIR__]),
            new EnumUsageProvider($this->providersEnabled),
        ];

        return [
            new ProvidedUsagesCollector($usageCacheStorage, $reflectionProvider, $providers, $excluders),
            new ClassDefinitionCollector($reflectionProvider),
            new MethodCallCollector($usageCacheStorage, $excluders),
            new ConstantFetchCollector($usageCacheStorage, $reflectionProvider, self::getContainer()->getByType(FileTypeMapper::class), $excluders),
            new PropertyAccessCollector($usageCacheStorage, $reflectionProvider, [__DIR__ . '/data/'], $excluders),
        ];
    }

    /**
     * @param non-empty-list<string> $files
     */
    #[DataProvider('provideFiles')]
    public function testVisibility(array $files): void
    {
        $this->analyzeFiles($files);
    }

    /**
     * Applies all fixes and executes the result. PHP must accept the new visibility of each member.
     *
     * @param non-empty-list<string> $files
     */
    #[DataProvider('provideFiles')]
    public function testFixedCodeRuns(array $files): void
    {
        $changes = [];

        foreach ($this->gatherAnalyserErrors($files) as $error) {
            if (!str_starts_with((string) $error->getIdentifier(), 'shipmonk.uselessVisibility.')) {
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

        $script .= $calls;

        $scriptFile = sys_get_temp_dir() . '/dcd-visibility-' . uniqid() . '-run.php';
        file_put_contents($scriptFile, $script);
        $tempFiles[] = $scriptFile;

        exec(PHP_BINARY . ' ' . $scriptFile . ' 2>&1', $output, $exitCode);

        foreach ($tempFiles as $tempFile) {
            unlink($tempFile);
        }

        self::assertSame(0, $exitCode, implode("\n", $output));
    }

    public function testVendorAncestorLimitsVisibilityWithoutProviders(): void
    {
        $this->providersEnabled = false;
        $this->analyzeFiles([__DIR__ . '/data/visibility/vendor-floor.php']);
    }

    public function testDeadMemberGetsNoVisibilityError(): void
    {
        $this->detectDead = true;
        $this->analyzeFiles([__DIR__ . '/data/visibility-dead/dead.php']);
    }

    public function testChangeVisibilityFormatter(): void
    {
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

        $analysisResult = new AnalysisResult($this->gatherAnalyserErrors([$file]), [], [], [], [], false, null, false, 0, false, []); // @phpstan-ignore phpstanApi.constructor
        $exitCode = (new ChangeVisibilityFormatter($fileSystem))->formatErrors($analysisResult, $output);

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
    public static function provideFiles(): iterable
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

    private function getUsageCacheStorage(): UsageCacheStorage
    {
        return $this->usageCacheStorage ??= new UsageCacheStorage(__DIR__ . '/../../cache', offloadCollectorData: true, editorMode: false);
    }

    /**
     * @return string[]
     */
    public static function getAdditionalConfigFiles(): array
    {
        return array_merge(
            parent::getAdditionalConfigFiles(),
            [__DIR__ . '/data/visitors.neon'],
        );
    }

}
