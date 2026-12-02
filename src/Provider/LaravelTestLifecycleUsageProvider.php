<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Provider;

use Composer\InstalledVersions;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use ReflectionProperty;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use function in_array;
use function strrpos;
use function substr;

/**
 * Laravel calls a setUp{Trait} and tearDown{Trait} hook for every trait a test case uses,
 * and the database traits read their settings off the test case with property_exists().
 *
 * @see \Illuminate\Foundation\Testing\Concerns\InteractsWithTestCaseLifecycle::setUpTraits()
 */
final class LaravelTestLifecycleUsageProvider extends ReflectionBasedMemberUsageProvider implements ActivatableUsageProvider
{

    /**
     * Vendor-declared ones, such as mockConsoleOutput or defaultHeaders, are left to VendorUsageProvider.
     *
     * @see \Illuminate\Foundation\Testing\RefreshDatabase::connectionsToTransact()
     * @see \Illuminate\Foundation\Testing\DatabaseTruncation
     * @see \Illuminate\Foundation\Testing\Traits\CanConfigureMigrationCommands
     */
    private const REFLECTED_PROPERTIES = [
        'connectionsToTransact',
        'connectionsToTruncate',
        'tablesToTruncate',
        'exceptTables',
        'seed',
        'seeder',
        'dropViews',
        'dropTypes',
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
        $usages = parent::getUsages($node, $scope);

        if ($node instanceof InClassNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
            $usages = [...$usages, ...$this->getHookUsages($node->getClassReflection())];
        }

        return $usages;
    }

    protected function shouldMarkPropertyAsRead(ReflectionProperty $property): ?VirtualUsageData
    {
        if (!in_array($property->getName(), self::REFLECTED_PROPERTIES, true)) {
            return null; // property names are case-sensitive, unlike the method names above
        }

        if (!$property->getDeclaringClass()->isSubclassOf('Illuminate\Foundation\Testing\TestCase')) {
            return null;
        }

        return VirtualUsageData::withNote('Laravel test database setting read via property_exists()');
    }

    /**
     * @return list<ClassMethodUsage>
     */
    private function getHookUsages(ClassReflection $classReflection): array
    {
        // setUpTraits() reads the traits of static::class, so only a concrete test case calls the hooks.
        // The hook can be declared in any ancestor; DeadCodeRule resolves the usage to the declaration.
        if ($classReflection->isAbstract() || !$classReflection->is('Illuminate\Foundation\Testing\TestCase')) {
            return [];
        }

        $usages = [];

        foreach ($classReflection->getTraits(recursive: true) as $trait) {
            foreach (['setUp', 'tearDown'] as $prefix) {
                $methodName = $prefix . $this->getClassBasename($trait->getName());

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

    private function getClassBasename(string $className): string
    {
        $lastSeparator = strrpos($className, '\\');

        return $lastSeparator !== false ? substr($className, $lastSeparator + 1) : $className;
    }

}
