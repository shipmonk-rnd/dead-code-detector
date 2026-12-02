<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Provider;

use Composer\InstalledVersions;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use function array_keys;
use function strrpos;
use function substr;

/**
 * Laravel calls a setUp{Trait} and tearDown{Trait} hook for every trait a test case uses,
 * and the database traits read their settings off the test case with property_exists().
 *
 * @see \Illuminate\Foundation\Testing\Concerns\InteractsWithTestCaseLifecycle::setUpTraits()
 */
final class LaravelTestLifecycleUsageProvider implements ActivatableUsageProvider
{

    /**
     * Vendor-declared ones, such as mockConsoleOutput or defaultHeaders, are left to VendorUsageProvider.
     */
    private const PROPERTIES_READ_BY_TRAIT = [
        'Illuminate\Foundation\Testing\DatabaseTransactions' => ['connectionsToTransact'],
        'Illuminate\Foundation\Testing\DatabaseTruncation' => ['connectionsToTruncate', 'tablesToTruncate', 'exceptTables'],
        'Illuminate\Foundation\Testing\RefreshDatabase' => ['connectionsToTransact'],
        'Illuminate\Foundation\Testing\Traits\CanConfigureMigrationCommands' => ['seed', 'seeder', 'dropViews', 'dropTypes'],
    ];

    private readonly bool $enabled;

    public function __construct(?bool $enabled)
    {
        $this->enabled = $enabled ?? InstalledVersions::isInstalled('laravel/framework');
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

        // Laravel works with the traits of the test case that runs, so only a concrete test case is relevant.
        // The member can be declared in any ancestor or trait; DeadCodeRule resolves the usage to the declaration.
        if ($classReflection->isAbstract() || !$classReflection->is('Illuminate\Foundation\Testing\TestCase')) {
            return [];
        }

        $traitNames = [];

        foreach ($classReflection->getTraits(recursive: true) as $trait) {
            $traitNames[] = $trait->getName();
        }

        return [
            ...$this->getHookUsages($classReflection, $traitNames),
            ...$this->getPropertyUsages($classReflection, $traitNames),
        ];
    }

    /**
     * @param list<string> $traitNames
     * @return list<ClassMethodUsage>
     */
    private function getHookUsages(
        ClassReflection $classReflection,
        array $traitNames,
    ): array
    {
        $usages = [];

        foreach ($traitNames as $traitName) {
            foreach (['setUp', 'tearDown'] as $prefix) {
                $methodName = $prefix . $this->getClassBasename($traitName);

                if (!$classReflection->hasNativeMethod($methodName)) {
                    continue;
                }

                if ($classReflection->getNativeMethod($methodName)->isPrivate()) {
                    continue; // Laravel calls the hook from the scope of its TestCase, so a private hook throws an Error
                }

                $usages[] = new ClassMethodUsage(
                    UsageOrigin::createVirtual($this, VirtualUsageData::withNote('Laravel test lifecycle hook')),
                    new ClassMethodRef($classReflection->getName(), $methodName, possibleDescendant: false),
                );
            }
        }

        return $usages;
    }

    /**
     * @param list<string> $traitNames
     * @return list<ClassPropertyUsage>
     */
    private function getPropertyUsages(
        ClassReflection $classReflection,
        array $traitNames,
    ): array
    {
        $propertyNames = [];

        foreach ($traitNames as $traitName) {
            foreach (self::PROPERTIES_READ_BY_TRAIT[$traitName] ?? [] as $propertyName) {
                $propertyNames[$propertyName] = true;
            }
        }

        $usages = [];

        foreach (array_keys($propertyNames) as $propertyName) {
            if (!$classReflection->hasNativeProperty($propertyName)) {
                continue;
            }

            if ($classReflection->getNativeProperty($propertyName)->isStatic()) {
                continue; // Laravel reads it as $this->{$name}, which gives null for a static property
            }

            $usages[] = new ClassPropertyUsage(
                UsageOrigin::createVirtual($this, VirtualUsageData::withNote('Laravel test database setting read via property_exists()')),
                new ClassPropertyRef($classReflection->getName(), $propertyName, possibleDescendant: false),
                AccessType::READ,
            );
        }

        return $usages;
    }

    private function getClassBasename(string $className): string
    {
        $lastSeparator = strrpos($className, '\\');

        return $lastSeparator !== false ? substr($className, $lastSeparator + 1) : $className;
    }

}
