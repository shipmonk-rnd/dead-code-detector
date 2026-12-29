<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Provider;

use Composer\InstalledVersions;
use PhpBench\Attributes\AfterMethods;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\ParamProviders;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionClass;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionEnum;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionMethod;
use PHPStan\Node\InClassNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Reflection\ReflectionHelper;
use function array_merge;
use function explode;
use function is_array;
use function is_string;
use function preg_match;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function trim;

final class PhpBenchUsageProvider implements ActivatableUsageProvider
{

    private readonly bool $enabled;

    private readonly PhpDocParser $phpDocParser;

    private readonly Lexer $lexer;

    public function __construct(
        ?bool $enabled,
        PhpDocParser $phpDocParser,
        Lexer $lexer,
    )
    {
        $this->enabled = $enabled ?? InstalledVersions::isInstalled('phpbench/phpbench');
        $this->phpDocParser = $phpDocParser;
        $this->lexer = $lexer;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getUsages(
        Node $node,
        Scope $scope,
    ): array
    {
        if (!$node instanceof InClassNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
            return [];
        }

        $classReflection = $node->getClassReflection();
        $className = $classReflection->getName();

        if (!str_ends_with($className, 'Bench')) {
            return [];
        }

        $usages = [];
        $classLevelParamProviders = [];
        $classLevelBeforeAfterMethods = [];

        // PhpBench applies class-level metadata of the whole hierarchy to every subject
        foreach ([$classReflection, ...$classReflection->getParents()] as $class) {
            $reflection = $class->getNativeReflection();

            $classLevelParamProviders = array_merge(
                $classLevelParamProviders,
                $this->getMethodNamesFromAnnotation($reflection->getDocComment(), '@ParamProviders'),
                $this->getParamProvidersFromAttributes($reflection),
            );
            $classLevelBeforeAfterMethods = array_merge(
                $classLevelBeforeAfterMethods,
                $this->getMethodNamesFromAnnotation($reflection->getDocComment(), '@BeforeMethods'),
                $this->getMethodNamesFromAnnotation($reflection->getDocComment(), '@AfterMethods'),
                $this->getMethodNamesFromAttribute($reflection, BeforeMethods::class),
                $this->getMethodNamesFromAttribute($reflection, AfterMethods::class),
            );
        }

        foreach ($classLevelParamProviders as $paramProvider) {
            $usages[] = $this->createUsage($className, $paramProvider, 'Param provider method, used by class-level metadata');
        }

        foreach ($classLevelBeforeAfterMethods as $beforeAfterMethod) {
            $usages[] = $this->createUsage($className, $beforeAfterMethod, 'Before/After method');
        }

        foreach ($classReflection->getNativeReflection()->getMethods() as $method) {
            if (!$method->isPublic()) {
                continue;
            }

            $methodName = $method->getName();

            $paramProviderMethods = array_merge(
                $this->getMethodNamesFromAnnotation($method->getDocComment(), '@ParamProviders'),
                $this->getParamProvidersFromAttributes($method),
            );

            foreach ($paramProviderMethods as $paramProvider) {
                $usages[] = $this->createUsage(
                    $className,
                    $paramProvider,
                    sprintf('Param provider method, used by %s', $methodName),
                );
            }

            $beforeAfterMethodsFromAttributes = array_merge(
                $this->getMethodNamesFromAttribute($method, BeforeMethods::class),
                $this->getMethodNamesFromAttribute($method, AfterMethods::class),
            );

            foreach ($beforeAfterMethodsFromAttributes as $beforeAfterMethod) {
                $usages[] = $this->createUsage(
                    $className,
                    $beforeAfterMethod,
                    sprintf('Before/After method, used by %s', $methodName),
                );
            }

            if ($this->isBenchmarkMethod($method)) {
                $usages[] = $this->createUsage($className, $methodName, 'Benchmark method');
            }
        }

        return $usages;
    }

    private function isBenchmarkMethod(ReflectionMethod $method): bool
    {
        return str_starts_with($method->getName(), 'bench');
    }

    /**
     * @param class-string $attributeClass
     * @return list<string>
     */
    private function getMethodNamesFromAttribute(
        ReflectionClass|ReflectionEnum|ReflectionMethod $reflection,
        string $attributeClass,
    ): array
    {
        $result = [];

        foreach (ReflectionHelper::getAttributes($reflection, $attributeClass) as $attribute) {
            $methods = $attribute->getArguments()[0] ?? $attribute->getArguments()['methods'] ?? [];
            if (!is_array($methods)) {
                $methods = [$methods];
            }

            foreach ($methods as $methodName) {
                if (is_string($methodName)) {
                    $result[] = $methodName;
                }
            }
        }

        return $result;
    }

    /**
     * @param false|string $rawPhpDoc
     * @return list<string>
     */
    private function getMethodNamesFromAnnotation(
        $rawPhpDoc,
        string $annotationName,
    ): array
    {
        if ($rawPhpDoc === false || !str_contains($rawPhpDoc, $annotationName)) {
            return [];
        }

        $tokens = new TokenIterator($this->lexer->tokenize($rawPhpDoc));
        $phpDoc = $this->phpDocParser->parse($tokens);

        $result = [];

        foreach ($phpDoc->getTagsByName($annotationName) as $tag) {
            $value = (string) $tag->value;

            // Extract content from parentheses: @BeforeMethods("setUp") -> "setUp"
            // or @BeforeMethods({"setUp", "tearDown"}) -> {"setUp", "tearDown"}
            if (preg_match('~\((.+)\)\s*$~', $value, $matches) === 1) {
                $value = $matches[1];
            }

            $value = trim($value);
            $value = trim($value, '"\'');

            // If it's a single method name, add it directly
            if (!str_contains($value, ',') && !str_contains($value, '{')) {
                $result[] = $value;
                continue;
            }

            // Handle array format: {"method1", "method2"}
            $value = trim($value, '{}');
            $methods = explode(',', $value);
            foreach ($methods as $method) {
                $method = trim($method);
                $method = trim($method, '"\'');
                if ($method !== '') {
                    $result[] = $method;
                }
            }
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    private function getParamProvidersFromAttributes(ReflectionClass|ReflectionEnum|ReflectionMethod $reflection): array
    {
        $result = [];

        foreach ($reflection->getAttributes(ParamProviders::class) as $providerAttributeReflection) {
            $providers = $providerAttributeReflection->getArguments()[0]
                ?? $providerAttributeReflection->getArguments()['providers']
                ?? [];

            if (!is_array($providers)) {
                $providers = [$providers];
            }

            foreach ($providers as $provider) {
                if (!is_string($provider)) {
                    continue;
                }

                $result[] = $provider;
            }
        }

        return $result;
    }

    private function createUsage(
        string $className,
        string $methodName,
        string $reason,
    ): ClassMethodUsage
    {
        return new ClassMethodUsage(
            UsageOrigin::createVirtual($this, VirtualUsageData::withNote($reason)),
            new ClassMethodRef(
                $className,
                $methodName,
                possibleDescendant: false,
            ),
        );
    }

}
