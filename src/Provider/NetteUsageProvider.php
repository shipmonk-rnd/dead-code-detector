<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Provider;

use Composer\InstalledVersions;
use LogicException;
use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use Nette\Application\UI\SignalReceiver;
use Nette\ComponentModel\Container;
use Nette\Neon\Entity;
use Nette\Neon\Neon;
use Nette\SmartObject;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\TypeCombinator;
use ReflectionMethod;
use ShipMonk\PHPStan\DeadCode\Naming\CaseInsensitiveName;
use function array_key_first;
use function array_keys;
use function array_map;
use function class_exists;
use function count;
use function explode;
use function file_get_contents;
use function is_array;
use function is_string;
use function lcfirst;
use function ltrim;
use function preg_match;
use function preg_match_all;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strpbrk;
use function strtolower;
use function substr;
use function ucfirst;
use const PREG_SET_ORDER;

final class NetteUsageProvider extends ReflectionBasedMemberUsageProvider implements ActivatableUsageProvider
{

    private readonly ReflectionProvider $reflectionProvider;

    private readonly bool $enabled;

    /**
     * @var array<string, array<string, true>>
     */
    private array $smartObjectCache = [];

    /**
     * Classes declaring a constructor invoked by the Nette DI container, collected from NEON `services:` config.
     *
     * @var array<class-string, true>
     */
    private array $serviceClasses = [];

    /**
     * Static methods called by the Nette DI container, collected from NEON `Class::method()` statements.
     *
     * @var array<class-string, array<string, true>>
     */
    private array $staticFactoryMethods = [];

    /**
     * Methods called by the Nette DI container on services, collected from NEON `@service::method` statements.
     *
     * @var array<class-string, array<string, true>>
     */
    private array $serviceMethods = [];

    /**
     * Methods called by the Nette DI container on services of a type, collected from NEON `@App\Foo::method` statements
     * and from the setup of decorators. The key is the lowercase method name.
     *
     * @var array<string, array<string, true>>
     */
    private array $typedServiceMethods = [];

    /**
     * @param list<string> $containerNeonPaths Paths to NEON files describing the DI container services
     */
    public function __construct(
        ReflectionProvider $reflectionProvider,
        ?bool $enabled,
        array $containerNeonPaths,
    )
    {
        $this->reflectionProvider = $reflectionProvider;
        $this->enabled = $enabled ?? $this->isNetteInstalled();

        if ($this->enabled && $containerNeonPaths !== []) {
            if (!class_exists(Neon::class)) {
                throw new LogicException('Install nette/neon to use the containerNeonPaths option of the Nette usage provider');
            }

            $serviceClasses = [];
            $namedServiceClasses = [];
            $serviceMethodCalls = [];

            foreach ($containerNeonPaths as $containerNeonPath) {
                $this->loadServicesFromNeon($containerNeonPath, $serviceClasses, $namedServiceClasses, $serviceMethodCalls);
            }

            foreach ($serviceMethodCalls as [$service, $method]) {
                $this->markServiceMethod($service, $method, $serviceClasses, $namedServiceClasses);
            }
        }
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function shouldMarkMethodAsUsed(ReflectionMethod $method): ?VirtualUsageData
    {
        $methodName = $method->getName();
        $class = $method->getDeclaringClass();
        $className = $class->getName();
        $reflection = $this->reflectionProvider->getClass($className);

        $magicUsage = $this->isNetteMagic($reflection, $methodName);

        if ($magicUsage !== null) {
            return $magicUsage;
        }

        if ($methodName === '__construct' && isset($this->serviceClasses[$className])) {
            return VirtualUsageData::withNote('Registered as a service in Nette DI container');
        }

        if ($method->isStatic() && isset($this->staticFactoryMethods[$className][$methodName])) {
            return VirtualUsageData::withNote('Called by Nette DI container');
        }

        if (isset($this->serviceMethods[$className][$methodName])) {
            return VirtualUsageData::withNote('Called on a service by Nette DI container');
        }

        // The service of the type can be registered outside the configured files (by an extension), so every class of the type counts
        foreach (array_keys($this->typedServiceMethods[strtolower($methodName)] ?? []) as $type) {
            if ($reflection->is($type)) {
                return VirtualUsageData::withNote('Called on a service by Nette DI container');
            }
        }

        return null;
    }

    private function isNetteMagic(
        ClassReflection $reflection,
        string $methodName,
    ): ?VirtualUsageData
    {
        if (
            CaseInsensitiveName::startsWith($methodName, 'handle')
            && $reflection->is(SignalReceiver::class)
        ) {
            return VirtualUsageData::withNote('Signal handler method');
        }

        if (
            CaseInsensitiveName::startsWith($methodName, 'createComponent')
            && $reflection->is(Container::class)
        ) {
            return VirtualUsageData::withNote('Component factory method');
        }

        if (
            CaseInsensitiveName::startsWith($methodName, 'render')
            && $reflection->is(Control::class)
        ) {
            return VirtualUsageData::withNote('Render method');
        }

        if (
            CaseInsensitiveName::startsWith($methodName, 'action')
            && $reflection->is(Presenter::class)
        ) {
            return VirtualUsageData::withNote('Presenter action method');
        }

        if (
            str_starts_with($methodName, 'inject')
            && $reflection->is(Presenter::class)
        ) {
            return VirtualUsageData::withNote('Presenter inject method');
        }

        if (
            $reflection->hasTraitUse(SmartObject::class)
        ) {
            if (str_starts_with($methodName, 'is')) {
                /** @var string $name cannot be false */
                $name = substr($methodName, 2);

            } elseif (str_starts_with($methodName, 'get') || str_starts_with($methodName, 'set')) {
                /** @var string $name cannot be false */
                $name = substr($methodName, 3);

            } else {
                $name = null;
            }

            if ($name !== null) {
                $name = lcfirst($name);
                $property = $this->getMagicProperties($reflection)[$name] ?? null;

                if ($property !== null) {
                    return VirtualUsageData::withNote('Access method for magic property ' . $name);
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, true>
     *
     * @see ObjectHelpers::getMagicProperties() Modified to use static reflection
     */
    private function getMagicProperties(ClassReflection $reflection): array
    {
        $rc = $reflection->getNativeReflection();
        $class = $rc->getName();

        if (isset($this->smartObjectCache[$class])) {
            return $this->smartObjectCache[$class];
        }

        preg_match_all(
            '~^  [ \t*]*  @property(|-read|-write|-deprecated)  [ \t]+  [^\s$]+  [ \t]+  \$  (\w+)  ()~mx',
            (string) $rc->getDocComment(),
            $matches,
            PREG_SET_ORDER,
        );

        $props = [];

        foreach ($matches as [, $type, $name]) {
            $uname = ucfirst($name);
            $write = $type !== '-read'
                && $rc->hasMethod($nm = 'set' . $uname)
                && ($rm = $rc->getMethod($nm))->name === $nm && !$rm->isPrivate() && !$rm->isStatic(); // @phpstan-ignore missingType.checkedException
            $read = $type !== '-write'
                && ($rc->hasMethod($nm = 'get' . $uname) || $rc->hasMethod($nm = 'is' . $uname))
                && ($rm = $rc->getMethod($nm))->name === $nm && !$rm->isPrivate() && !$rm->isStatic(); // @phpstan-ignore missingType.checkedException

            if ($read || $write) {
                $props[$name] = true;
            }
        }

        foreach ($reflection->getTraits() as $trait) {
            $props += $this->getMagicProperties($trait);
        }

        foreach ($reflection->getParents() as $parent) {
            $props += $this->getMagicProperties($parent);
        }

        $this->smartObjectCache[$class] = $props;
        return $props;
    }

    /**
     * Extracts the FQCNs the container instantiates from a NEON `services:` block.
     *
     * @return list<class-string>
     */
    public static function findServiceClassesInNeon(string $neonContent): array
    {
        $decoded = self::decodeNeon($neonContent);

        if (!isset($decoded['services']) || !is_array($decoded['services'])) {
            return [];
        }

        $classes = [];

        foreach ($decoded['services'] as $entry) {
            $class = self::resolveServiceClass($entry);

            if ($class !== null) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    /**
     * Extracts the classes of services named in a NEON `services:` block, so `@name` references can be resolved.
     * The `!` suffix of the name is kept.
     *
     * @return array<string, list<string>|null> See resolveServiceTypes(), null when the service is removed by `name: false`
     */
    public static function findNamedServiceClassesInNeon(string $neonContent): array
    {
        $decoded = self::decodeNeon($neonContent);

        if (!isset($decoded['services']) || !is_array($decoded['services'])) {
            return [];
        }

        $classes = [];

        foreach ($decoded['services'] as $name => $entry) {
            if (is_string($name) && self::extractServiceKeyType($name) === null) {
                $classes[$name] = $entry === false ? null : self::resolveServiceTypes($entry);
            }
        }

        return $classes;
    }

    /**
     * @param list<class-string> $serviceClasses
     * @param array<string, list<string>> $namedServiceClasses
     * @param list<array{string, string}> $serviceMethodCalls
     */
    private function loadServicesFromNeon(
        string $containerNeonPath,
        array &$serviceClasses,
        array &$namedServiceClasses,
        array &$serviceMethodCalls,
    ): void
    {
        $contents = file_get_contents($containerNeonPath);

        if ($contents === false) {
            throw new LogicException(sprintf('Nette container file %s does not exist or is not readable', $containerNeonPath));
        }

        foreach (self::findServiceClassesInNeon($contents) as $class) {
            $serviceClasses[] = $class;

            if ($this->reflectionProvider->hasClass($class)) {
                $this->markServiceClass($class);
            }
        }

        // Definitions of the same service in multiple files are merged, the `!` suffix of the name replaces the previous one
        foreach (self::findNamedServiceClassesInNeon($contents) as $key => $classes) {
            $name = self::normalizeServiceName($key);

            if ($name !== $key) {
                unset($namedServiceClasses[$name]);
            }

            if ($classes === null) {
                unset($namedServiceClasses[$name]);
            } else {
                $namedServiceClasses[$name] = [...($namedServiceClasses[$name] ?? []), ...$classes];
            }
        }

        $statements = self::findStatementsInNeon($contents);

        foreach ($statements['classes'] as $class) {
            if ($this->reflectionProvider->hasClass($class)) {
                $this->markConstructorDeclaringClass($this->reflectionProvider->getClass($class));
            }
        }

        foreach ($statements['staticMethods'] as [$class, $method]) {
            if (!$this->reflectionProvider->hasClass($class)) {
                continue;
            }

            $classReflection = $this->reflectionProvider->getClass($class);

            if ($classReflection->hasNativeMethod($method)) {
                $methodReflection = $classReflection->getNativeMethod($method);
                $this->staticFactoryMethods[$methodReflection->getDeclaringClass()->getName()][$methodReflection->getName()] = true;
            }
        }

        $serviceMethodCalls = [...$serviceMethodCalls, ...$statements['serviceMethods']];
    }

    /**
     * Marks the method on the service of a `@service::method` statement.
     *
     * @param list<class-string> $serviceClasses
     * @param array<string, list<string>> $namedServiceClasses
     */
    private function markServiceMethod(
        string $service,
        string $method,
        array $serviceClasses,
        array $namedServiceClasses,
    ): void
    {
        $references = [];

        foreach ($this->resolveServiceReference($service, $namedServiceClasses) as $reference) {
            $references = [...$references, ...$this->resolveSetupOfGeneratedFactory($reference, $method)];
        }

        foreach ($references as $reference) {
            $type = ltrim($reference, '\\');
            $classes = [$type];

            if ($type !== $reference) {
                $this->typedServiceMethods[strtolower($method)][$type] = true;

                // A registered service can inherit the method from a parent that is not of the type, shouldMarkMethodAsUsed() does not match such a parent
                foreach ($serviceClasses as $serviceClass) {
                    if ($this->reflectionProvider->hasClass($serviceClass) && $this->reflectionProvider->getClass($serviceClass)->is($type)) {
                        $classes[] = $serviceClass;
                    }
                }
            }

            foreach ($classes as $class) {
                if (!$this->reflectionProvider->hasClass($class)) {
                    continue;
                }

                $classReflection = $this->reflectionProvider->getClass($class);

                if ($classReflection->hasNativeMethod($method)) {
                    $methodReflection = $classReflection->getNativeMethod($method);
                    $this->serviceMethods[$methodReflection->getDeclaringClass()->getName()][$methodReflection->getName()] = true;
                }
            }
        }
    }

    /**
     * The interface of a generated factory has only the `create()` method. Any other method is called by a setup,
     * which Nette DI adds to the product. The definition with the setup does not need to know it is a factory,
     * it can be a decorator or a definition merged from another file.
     *
     * A class can implement such an interface too, then the setup runs on that class. So the interface stays a reference.
     *
     * @return list<string>
     */
    private function resolveSetupOfGeneratedFactory(
        string $reference,
        string $method,
    ): array
    {
        $class = ltrim($reference, '\\');

        if (strtolower($method) === 'create' || !$this->reflectionProvider->hasClass($class)) {
            return [$reference];
        }

        $classReflection = $this->reflectionProvider->getClass($class);

        if (
            !$classReflection->isInterface()
            || !$classReflection->hasNativeMethod('create')
            || count($classReflection->getNativeReflection()->getMethods()) !== 1
        ) {
            return [$reference];
        }

        return [$reference, ...array_map(static fn (string $product): string => '\\' . $product, $this->getReturnedClasses($classReflection, 'create'))];
    }

    /**
     * Resolves a reference to a service:
     * - `name` references a named service
     * - `App\Foo` (a reference containing a backslash) references the service of that type
     * - `@name` and `@App\Foo` are an alias of the referenced service
     * - `name::create()` and `\App\Foo::create()` reference the object returned by the method
     *
     * @param array<string, list<string>> $namedServiceClasses
     * @param array<string, true> $visited Services can reference each other in a cycle
     * @return list<string> Class names, a leading backslash marks a type the service can be a subclass of
     */
    private function resolveServiceReference(
        string $reference,
        array $namedServiceClasses,
        array $visited = [],
    ): array
    {
        if (isset($visited[$reference])) {
            return [];
        }

        $visited[$reference] = true;
        $resolved = [];

        if (str_ends_with($reference, '()')) {
            $parts = explode('::', substr($reference, 0, -2), 2);
            $service = $parts[0];
            $method = $parts[1] ?? '';

            foreach ($this->resolveServiceReference($service, $namedServiceClasses, $visited) as $class) {
                $class = ltrim($class, '\\');

                if ($this->reflectionProvider->hasClass($class)) {
                    foreach ($this->getReturnedClasses($this->reflectionProvider->getClass($class), $method) as $returnedClass) {
                        $resolved[] = '\\' . $returnedClass;
                    }
                }
            }

            return $resolved;
        }

        if (str_starts_with($reference, '@')) {
            return $this->resolveServiceReference(substr($reference, 1), $namedServiceClasses, $visited);
        }

        if (str_contains($reference, '\\')) {
            return ['\\' . ltrim($reference, '\\')];
        }

        foreach ($namedServiceClasses[$reference] ?? [] as $class) {
            if (str_ends_with($class, '()') || str_starts_with($class, '@')) {
                $resolved = [...$resolved, ...$this->resolveServiceReference($class, $namedServiceClasses, $visited)];
            } else {
                $resolved[] = $class;
            }
        }

        return $resolved;
    }

    /**
     * Extracts NEON statements (entities) the DI container evaluates, the NeonAdapter converts them into DI statements:
     * - `Class(...)` creates the class instance (e.g. service arguments or extension configs like Sentry integrations)
     * - `Class::method(...)` calls the static method (e.g. service factory `- App\Registry::create()`)
     * - `@service::method(...)` calls the method of the service (e.g. service factory `- @registry::create()`)
     *
     * A service creator and a setup item can also be a callable without parentheses (`App\Registry::create`,
     * `[App\Registry, create]`, `@registry::create`, `[@registry, create]`), Nette DI wraps it into the same statement.
     * A setup item `method(...)`, `method` or `@self::method(...)` calls the method of the set up service.
     * The setup of a generated factory (`implement`) runs on the product of the factory.
     *
     * The `parameters` section is skipped, statements there are evaluated only when the parameter is used.
     *
     * @return array{classes: list<class-string>, staticMethods: list<array{class-string, string}>, serviceMethods: list<array{string, string}>}
     */
    public static function findStatementsInNeon(string $neonContent): array
    {
        $decoded = self::decodeNeon($neonContent);
        $result = ['classes' => [], 'staticMethods' => [], 'serviceMethods' => []];

        // Setup is collected with the set up service, the remaining statements are collected below
        $services = is_array($decoded['services'] ?? null) ? $decoded['services'] : [];

        foreach ($services as $name => $service) {
            // A definition with items 0 and 1 is the creator itself, see DefinitionSchema::normalize()
            if (!is_array($service) || isset($service[0], $service[1])) {
                self::collectCallable($service, $result, []);
                continue;
            }

            if (($service['imported'] ?? null) === true) {
                continue;
            }

            self::collectCallable($service['create'] ?? $service['factory'] ?? $service['class'] ?? null, $result, []);

            if (isset($service['implement'])) {
                $selfReferences = self::resolveFactoryProductReferences($service);
            } elseif (is_string($name)) {
                $keyType = self::extractServiceKeyType($name);
                $selfReferences = [$keyType === null ? self::normalizeServiceName($name) : '\\' . $keyType];
            } else {
                $selfReferences = array_map(static fn (string $class): string => str_ends_with($class, '()') || str_starts_with($class, '@') ? $class : '\\' . ltrim($class, '\\'), self::resolveServiceTypes($service));
            }

            self::collectSetup($service['setup'] ?? null, $selfReferences, $result);
            unset($service['setup']);
            $services[$name] = $service;
        }

        $decorators = is_array($decoded['decorator'] ?? null) ? $decoded['decorator'] : [];

        foreach ($decorators as $type => $decorator) {
            if (!is_array($decorator)) {
                continue;
            }

            // The decorator sets up every service of the type
            $class = is_string($type) ? self::extractClassName($type) : null;
            self::collectSetup($decorator['setup'] ?? null, $class === null ? [] : ['\\' . $class], $result);
            unset($decorator['setup']);
            $decorators[$type] = $decorator;
        }

        $decoded['services'] = $services;
        $decoded['decorator'] = $decorators;
        unset($decoded['parameters'], $decoded['includes']);
        self::collectStatements($decoded, $result, []);

        return $result;
    }

    /**
     * @param list<string> $selfReferences References to the set up service
     * @param array{classes: list<class-string>, staticMethods: list<array{class-string, string}>, serviceMethods: list<array{string, string}>} $result
     */
    private static function collectSetup(
        mixed $setup,
        array $selfReferences,
        array &$result,
    ): void
    {
        if (!is_array($setup)) {
            return;
        }

        foreach ($setup as $item) {
            if ($item instanceof Entity) {
                if (is_string($item->value)) {
                    self::collectSetupStatement($item->value, true, $selfReferences, $result);
                } else {
                    self::collectCallable($item->value, $result, $selfReferences);
                }

                self::collectStatements($item->attributes, $result, $selfReferences);

            } elseif (is_string($item)) {
                self::collectSetupStatement($item, false, $selfReferences, $result);

            } elseif (is_array($item)) {
                // An array item `[$member => $arguments]` is a statement too, see ServicesExtension::updateDefinition()
                $member = array_key_first($item);

                if (is_string($member)) {
                    self::collectSetupStatement($member, false, $selfReferences, $result);
                }

                self::collectStatements($item, $result, $selfReferences);
            }
        }
    }

    /**
     * @param list<string> $selfReferences
     * @param array{classes: list<class-string>, staticMethods: list<array{class-string, string}>, serviceMethods: list<array{string, string}>} $result
     */
    private static function collectSetupStatement(
        string $statement,
        bool $isEntity,
        array $selfReferences,
        array &$result,
    ): void
    {
        // Nette DI calls a setup item without `:@?\` on the set up service, see ServiceDefinition::prependSelf()
        if (strpbrk($statement, ':@?\\') === false) {
            if (self::isMethodName($statement)) {
                foreach ($selfReferences as $selfReference) {
                    $result['serviceMethods'][] = [$selfReference, $statement];
                }
            }

            return;
        }

        if (self::collectCallable($statement, $result, $selfReferences) || !$isEntity) {
            return;
        }

        $class = self::extractClassName($statement);

        if ($class !== null) {
            $result['classes'][] = $class;
        }
    }

    /**
     * Collects `Class::method` as a static method and `@service::method` as a service method.
     *
     * @param array{classes: list<class-string>, staticMethods: list<array{class-string, string}>, serviceMethods: list<array{string, string}>} $result
     * @param list<string> $selfReferences References to the service `@self` stands for
     */
    private static function collectCallable(
        mixed $callable,
        array &$result,
        array $selfReferences,
    ): bool
    {
        $parts = is_string($callable) ? explode('::', $callable, 2) : $callable;

        if (!is_array($parts) || count($parts) !== 2 || !isset($parts[0], $parts[1]) || !is_string($parts[0]) || !is_string($parts[1])) {
            return false;
        }

        if (!self::isMethodName($parts[1])) {
            return false;
        }

        if (str_starts_with($parts[0], '@')) {
            $service = substr($parts[0], 1);

            if ($service === 'self') {
                $services = $selfReferences;

            // A name contains no backslash, a type does, see Nette\DI\Definitions\Reference
            } elseif (str_contains($service, '\\') ? self::extractClassName($service) !== null : preg_match('/^\S+$/', $service) === 1) {
                $services = [$service];

            } else {
                return false;
            }

            foreach ($services as $serviceReference) {
                $result['serviceMethods'][] = [$serviceReference, $parts[1]];
            }

            return true;
        }

        $class = self::extractClassName($parts[0]);

        if ($class === null) {
            return false;
        }

        $result['staticMethods'][] = [$class, $parts[1]];
        return true;
    }

    /**
     * @param array{classes: list<class-string>, staticMethods: list<array{class-string, string}>, serviceMethods: list<array{string, string}>} $result
     * @param list<string> $selfReferences References to the service `@self` stands for, empty outside of setup
     */
    private static function collectStatements(
        mixed $value,
        array &$result,
        array $selfReferences,
    ): void
    {
        if ($value instanceof Entity) {
            if (!self::collectCallable($value->value, $result, $selfReferences) && is_string($value->value)) {
                $class = self::extractClassName($value->value);

                if ($class !== null) {
                    $result['classes'][] = $class;
                }
            }

            self::collectStatements($value->attributes, $result, $selfReferences);
            return;
        }

        if (is_array($value)) {
            // Imported services are provided at runtime, not instantiated by the container
            if (($value['imported'] ?? null) === true) {
                return;
            }

            foreach ($value as $item) {
                self::collectStatements($item, $result, $selfReferences);
            }
        }
    }

    /**
     * Classes the service is an instance of. A generated factory or accessor implements the `implement` interface,
     * the `create` class is its product then. An imported service has its `type` too.
     *
     * The class is known only when the container instantiates it. A service from a factory call and an imported service
     * can be a subclass of the `type`, a leading backslash marks such a type. Without a `type`, the factory call
     * or the alias is returned, see resolveServiceReference().
     *
     * @return list<string>
     */
    private static function resolveServiceTypes(mixed $definition): array
    {
        if (!is_array($definition) || isset($definition[0], $definition[1])) {
            $definition = ['create' => $definition];
        }

        if (isset($definition['implement'])) {
            $class = self::resolveServiceClass($definition['implement']);
            return $class === null ? [] : [$class];
        }

        $creator = $definition['create'] ?? $definition['factory'] ?? null;
        $creatorClass = is_array($creator) ? null : self::resolveServiceClass($creator);
        $isImported = ($definition['imported'] ?? null) === true;
        $typePrefix = $isImported || ($creator !== null && $creatorClass === null) ? '\\' : '';
        $classes = [];

        foreach (['type', 'class'] as $key) {
            $value = $definition[$key] ?? null;
            $class = is_array($value) ? null : self::resolveServiceClass($value);

            if ($class !== null) {
                $classes[] = $typePrefix . $class;
            }
        }

        if ($creatorClass !== null) {
            $classes[] = $creatorClass;
        }

        if ($classes === []) {
            $creator ??= $definition['class'] ?? null;

            // An alias of another service
            if (is_string($creator) && preg_match('/^@[^\s:@]+$/', $creator) === 1) {
                return [$creator];
            }

            $factoryCall = self::resolveFactoryCallReference($creator);
            return $factoryCall === null ? [] : [$factoryCall];
        }

        return $classes;
    }

    /**
     * Reference to the object returned by a factory call (`App\Foo::create()`, `@foo::create()`)
     */
    private static function resolveFactoryCallReference(mixed $creator): ?string
    {
        $calls = ['classes' => [], 'staticMethods' => [], 'serviceMethods' => []];
        self::collectCallable($creator instanceof Entity ? $creator->value : $creator, $calls, []);

        foreach ($calls['staticMethods'] as [$class, $method]) {
            return '\\' . $class . '::' . $method . '()';
        }

        foreach ($calls['serviceMethods'] as [$service, $method]) {
            return $service . '::' . $method . '()';
        }

        return null;
    }

    /**
     * References to the product of a generated factory. Nette DI adds the setup of the factory to the product,
     * see ServicesExtension::updateFactoryDefinition(). Without a product class in the definition,
     * the product is the return type of the `create()` method of the interface.
     *
     * @param array<mixed> $definition
     * @return list<string>
     */
    private static function resolveFactoryProductReferences(array $definition): array
    {
        foreach (['create', 'factory', 'type', 'class', 'implement'] as $key) {
            $value = $definition[$key] ?? null;
            $class = is_string($value) || $value instanceof Entity ? self::resolveServiceClass($value) : null;

            if ($class !== null) {
                return ['\\' . $class . ($key === 'implement' ? '::create()' : '')];
            }
        }

        return [];
    }

    /**
     * The `!` suffix is removed from all keys as NeonAdapter::process() does, only the names of services keep it.
     *
     * @return array<mixed>
     */
    private static function decodeNeon(string $neonContent): array
    {
        $decoded = Neon::decode($neonContent);
        $result = [];

        foreach (is_array($decoded) ? $decoded : [] as $key => $section) {
            $name = is_string($key) ? self::normalizeServiceName($key) : $key;

            if ($name === 'services' && is_array($section)) {
                $result[$name] = array_map(self::removeKeySuffixes(...), $section);
            } else {
                $result[$name] = self::removeKeySuffixes($section);
            }
        }

        return $result;
    }

    private static function removeKeySuffixes(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        $result = [];

        foreach ($value as $key => $item) {
            $result[is_string($key) ? self::normalizeServiceName($key) : $key] = self::removeKeySuffixes($item);
        }

        return $result;
    }

    /**
     * The `!` suffix only prevents merging with the definition from a previous file, see NeonAdapter::process()
     */
    private static function normalizeServiceName(string $name): string
    {
        return str_ends_with($name, '!') ? substr($name, 0, -1) : $name;
    }

    /**
     * A key `@App\Foo` is not a service name. It alters the existing service of that type,
     * which an extension can register. See ServicesExtension::convertKeyToName()
     *
     * @return class-string|null
     */
    private static function extractServiceKeyType(string $key): ?string
    {
        $name = self::normalizeServiceName($key);

        return str_starts_with($name, '@') ? self::extractClassName(substr($name, 1)) : null;
    }

    private static function isMethodName(string $name): bool
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) === 1;
    }

    /**
     * @param class-string $class
     */
    private function markServiceClass(string $class): void
    {
        $classReflection = $this->reflectionProvider->getClass($class);

        $this->markConstructorDeclaringClass($classReflection);

        // Automatically generated factory interfaces: Nette DI generates a class implementing
        // the interface whose create() returns `new ReturnType(...)`. That return type's
        // constructor also needs to be marked as used - there is no statically visible `new`.
        foreach (($classReflection->isInterface() ? $this->getReturnedClasses($classReflection, 'create') : []) as $productClass) {
            if ($this->reflectionProvider->hasClass($productClass)) {
                $this->markConstructorDeclaringClass($this->reflectionProvider->getClass($productClass));
            }
        }
    }

    /**
     * @return list<string>
     */
    private function getReturnedClasses(
        ClassReflection $classReflection,
        string $method,
    ): array
    {
        if (!$classReflection->hasNativeMethod($method)) {
            return [];
        }

        $returnedClasses = [];

        foreach ($classReflection->getNativeMethod($method)->getVariants() as $variant) {
            // A factory call can return null, see Resolver::resolveEntityType()
            foreach (TypeCombinator::removeNull($variant->getReturnType())->getObjectClassNames() as $returnedClass) {
                $returnedClasses[] = $returnedClass;
            }
        }

        return $returnedClasses;
    }

    /**
     * Records the class that actually declares the constructor, so a service that inherits its
     * constructor credits the declaring ancestor (matching where the dead-code rule reports it).
     */
    private function markConstructorDeclaringClass(ClassReflection $classReflection): void
    {
        if (!$classReflection->hasConstructor()) {
            return;
        }

        $this->serviceClasses[$classReflection->getConstructor()->getDeclaringClass()->getName()] = true;
    }

    /**
     * @return class-string|null
     */
    private static function resolveServiceClass(mixed $value): ?string
    {
        if (is_string($value)) {
            return self::extractClassName($value);
        }

        if ($value instanceof Entity && is_string($value->value)) {
            return self::extractClassName($value->value);
        }

        if (is_array($value)) {
            // Imported services are provided at runtime (e.g. via addImportedDefinition), not instantiated by the container.
            if (($value['imported'] ?? null) === true) {
                return null;
            }

            if (isset($value['create'])) {
                return self::resolveServiceClass($value['create']);
            }

            if (isset($value['factory'])) { // legacy alias of create
                return self::resolveServiceClass($value['factory']);
            }

            if (isset($value['class'])) {
                return self::resolveServiceClass($value['class']);
            }

            if (isset($value['type'])) {
                return self::resolveServiceClass($value['type']);
            }

            if (isset($value['implement'])) {
                return self::resolveServiceClass($value['implement']);
            }
        }

        return null;
    }

    /**
     * @return class-string|null
     */
    private static function extractClassName(string $value): ?string
    {
        // Reject @serviceName::method references, callables, values with spaces etc.
        if (preg_match('/^\\\\?[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $value) !== 1) {
            return null;
        }

        /** @var class-string $normalised */
        $normalised = ltrim($value, '\\');

        return $normalised;
    }

    private function isNetteInstalled(): bool
    {
        return InstalledVersions::isInstalled('nette/application')
            || InstalledVersions::isInstalled('nette/component-model')
            || InstalledVersions::isInstalled('nette/utils');
    }

}
