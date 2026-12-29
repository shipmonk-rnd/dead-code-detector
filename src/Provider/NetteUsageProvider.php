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
use ReflectionMethod;
use ShipMonk\PHPStan\DeadCode\Naming\CaseInsensitiveName;
use function array_keys;
use function array_replace;
use function class_exists;
use function count;
use function explode;
use function file_get_contents;
use function is_array;
use function is_int;
use function is_string;
use function lcfirst;
use function ltrim;
use function preg_match;
use function preg_match_all;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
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
     * Methods `injectXxx` of services with `inject: true`, collected from NEON config.
     *
     * @var array<class-string, array<string, true>>
     */
    private array $injectMethods = [];

    /**
     * Types with `inject: true` whose service can be any class of the type (decorators, services from a factory call).
     *
     * @var array<string, true>
     */
    private array $injectedTypes = [];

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

            $neonContents = [];

            foreach ($containerNeonPaths as $containerNeonPath) {
                $neonContents[] = $this->loadServicesFromNeon($containerNeonPath);
            }

            $this->markInjectMethods($neonContents);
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

        // See InjectExtension::getInjectMethods()
        if (str_starts_with($methodName, 'inject') && $method->isPublic()) {
            if (isset($this->injectMethods[$className][$methodName])) {
                return VirtualUsageData::withNote('Inject method called by Nette DI container');
            }

            foreach (array_keys($this->injectedTypes) as $type) {
                if ($reflection->is($type)) {
                    return VirtualUsageData::withNote('Inject method called by Nette DI container');
                }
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
        $decoded = Neon::decode($neonContent);

        if (!is_array($decoded) || !isset($decoded['services']) || !is_array($decoded['services'])) {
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

    private function loadServicesFromNeon(string $containerNeonPath): string
    {
        $contents = file_get_contents($containerNeonPath);

        if ($contents === false) {
            throw new LogicException(sprintf('Nette container file %s does not exist or is not readable', $containerNeonPath));
        }

        foreach (self::findServiceClassesInNeon($contents) as $class) {
            if ($this->reflectionProvider->hasClass($class)) {
                $this->markServiceClass($class);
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
                $declaringClass = $classReflection->getNativeMethod($method)->getDeclaringClass()->getName();
                $this->staticFactoryMethods[$declaringClass][$method] = true;
            }
        }

        return $contents;
    }

    /**
     * @param list<string> $neonContents
     */
    private function markInjectMethods(array $neonContents): void
    {
        ['services' => $services, 'decorators' => $types] = self::findInjectedServicesInNeon($neonContents);

        // A reference `@App\Foo` or a service from a factory call can be any class of the type, the same as for a decorator
        foreach ($services as $service) {
            if ($service['inject'] && !$service['isExact'] && $service['product'] === null) {
                $types[] = $service['class'];
            }
        }

        foreach ($services as $service) {
            if (!$this->reflectionProvider->hasClass($service['class'])) {
                continue;
            }

            $serviceReflection = $this->reflectionProvider->getClass($service['class']);
            $targets = [$service['class']];

            // The container injects into the product of a generated factory
            if ($this->isGeneratedFactory($serviceReflection)) {
                $targets = $service['product'] === null ? $this->getFactoryProductClasses($serviceReflection) : [$service['product']];
            }

            foreach ($targets as $target) {
                if (!$this->reflectionProvider->hasClass($target)) {
                    continue;
                }

                $targetReflection = $this->reflectionProvider->getClass($target);
                $isOfInjectedType = false;

                foreach ($types as $type) {
                    $isOfInjectedType = $isOfInjectedType || $serviceReflection->is($type) || $targetReflection->is($type);
                }

                if (!$service['inject'] && !$isOfInjectedType) {
                    continue;
                }

                $this->markInjectMethodsOfClass($targetReflection);

                if (!$service['isExact'] || $targetReflection->isInterface() || $targetReflection->isAbstract()) {
                    $this->injectedTypes[$target] = true;
                }
            }
        }

        // The service of the type can be registered outside the configured files (by an extension), so every class of the type counts
        foreach ($types as $type) {
            if (!$this->reflectionProvider->hasClass($type)) {
                continue;
            }

            $typeReflection = $this->reflectionProvider->getClass($type);
            $injectedClasses = $this->isGeneratedFactory($typeReflection) ? $this->getFactoryProductClasses($typeReflection) : [$type];

            foreach ($injectedClasses as $injectedClass) {
                if ($this->reflectionProvider->hasClass($injectedClass)) {
                    $this->injectedTypes[$injectedClass] = true;
                    $this->markInjectMethodsOfClass($this->reflectionProvider->getClass($injectedClass));
                }
            }
        }
    }

    /**
     * Marks the methods in their declaring classes, a parent does not need to be of the injected type.
     */
    private function markInjectMethodsOfClass(ClassReflection $classReflection): void
    {
        foreach ($classReflection->getNativeReflection()->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (str_starts_with($method->getName(), 'inject')) {
                $this->injectMethods[$method->getDeclaringClass()->getName()][$method->getName()] = true;
            }
        }
    }

    /**
     * See FactoryDefinition::setImplement()
     */
    private function isGeneratedFactory(ClassReflection $classReflection): bool
    {
        return $classReflection->isInterface()
            && $classReflection->hasNativeMethod('create')
            && count($classReflection->getNativeReflection()->getMethods()) === 1;
    }

    /**
     * Extracts services and decorators InjectExtension works with. Definitions of the same service in multiple files are merged.
     * - `class` is the class of the service, or the interface of a generated factory
     * - `product` is the class created by the generated factory, null when only its `create()` method knows it
     * - `isExact` is false when the service can be a subclass of the class
     *
     * @param list<string> $neonContents
     * @return array{services: list<array{class: class-string, product: class-string|null, isExact: bool, inject: bool}>, decorators: list<class-string>}
     */
    public static function findInjectedServicesInNeon(array $neonContents): array
    {
        $services = [];
        $decorators = [];

        foreach ($neonContents as $neonContent) {
            $decoded = Neon::decode($neonContent);

            if (!is_array($decoded)) {
                continue;
            }

            // The `!` suffix prevents merging with the previous files, see NeonAdapter::process()
            $services = isset($decoded['services!']) ? [] : $services;
            $decorators = isset($decoded['decorator!']) ? [] : $decorators;

            foreach (self::getNeonSection($decoded, 'services') as $name => $value) {
                $definition = self::normalizeDefinition($value);

                if (!is_string($name)) {
                    $services[] = $definition;
                    continue;
                }

                $serviceName = '@' . self::removeReplaceSuffix($name);
                $isMerged = !str_ends_with($name, '!') && $value !== false;
                $services[$serviceName] = $isMerged ? array_replace($services[$serviceName] ?? [], $definition) : $definition;
            }

            foreach (self::getNeonSection($decoded, 'decorator') as $name => $value) {
                if (is_string($name) && is_array($value)) {
                    $type = self::removeReplaceSuffix($name);
                    $previous = $type === $name ? $decorators[$type] ?? [] : [];
                    $decorators[$type] = array_replace($previous, self::normalizeDefinition($value));
                }
            }
        }

        $result = ['services' => [], 'decorators' => []];

        foreach ($services as $name => $definition) {
            if (($definition['imported'] ?? null) === true) {
                continue;
            }

            // A key `@App\Foo` alters the existing service of that type, see ServicesExtension::convertKeyToName()
            if (is_string($name) && str_starts_with($name, '@@') && !isset($definition['create']) && !isset($definition['type'])) {
                $definition['create'] = substr($name, 1);
            }

            $service = self::resolveInjectedService($definition, $services);

            if ($service !== null) {
                // ServicesExtension::updateDefinition() adds the tag after the `inject` key, so the tag wins
                $inject = $definition['injectTag'] ?? $definition['inject'] ?? null;
                $result['services'][] = [...$service, 'inject' => $inject === true];
            }
        }

        foreach ($decorators as $type => $decorator) {
            // DecoratorExtension::beforeCompile() overwrites the tag by the `inject` key
            $inject = $decorator['inject'] ?? $decorator['injectTag'] ?? null;
            $class = $inject === true ? self::extractClassName($type) : null;

            if ($class !== null) {
                $result['decorators'][] = $class;
            }
        }

        return $result;
    }

    /**
     * @param array<mixed> $definition
     * @param array<array<mixed>> $services
     * @param array<string, true> $visited Aliases can reference each other in a cycle
     * @return array{class: class-string, product: class-string|null, isExact: bool}|null
     */
    private static function resolveInjectedService(
        array $definition,
        array $services,
        array $visited = [],
    ): ?array
    {
        $creator = $definition['create'] ?? null;
        $creatorClass = is_array($creator) ? null : self::resolveServiceClass($creator);
        $type = self::resolveServiceClass($definition['type'] ?? null);

        if (isset($definition['implement'])) {
            $factory = self::resolveServiceClass($definition['implement']);

            // The `type` overrides the creator, see ServicesExtension::updateFactoryDefinition()
            return $factory === null ? null : [
                'class' => $factory,
                'product' => $type ?? $creatorClass,
                'isExact' => $type !== null || $creator === null || $creatorClass !== null,
            ];
        }

        if ($creatorClass !== null) {
            // The short form of a generated factory `App\FooFactory(App\Foo)`, see DefinitionSchema::normalize()
            $argument = $creator instanceof Entity && count($creator->attributes) === 1 ? $creator->attributes[0] ?? null : null;
            $product = is_array($argument) ? null : self::resolveServiceClass($argument);

            return ['class' => $creatorClass, 'product' => $product, 'isExact' => $argument === null || $product !== null];
        }

        // An alias `create: @foo` is resolved to the referenced service
        if (is_string($creator) && isset($services[$creator]) && !isset($visited[$creator])) {
            $aliased = self::resolveInjectedService($services[$creator], $services, $visited + [$creator => true]);

            if ($aliased !== null) {
                return $aliased;
            }
        }

        if ($type !== null) {
            return ['class' => $type, 'product' => null, 'isExact' => $creator === null];
        }

        $referencedType = is_string($creator) && str_starts_with($creator, '@') && str_contains($creator, '\\')
            ? self::extractClassName(substr($creator, 1))
            : null;

        return $referencedType === null ? null : ['class' => $referencedType, 'product' => null, 'isExact' => false];
    }

    private static function removeReplaceSuffix(string $key): string
    {
        return str_ends_with($key, '!') ? substr($key, 0, -1) : $key;
    }

    /**
     * @param array<mixed> $decoded
     * @return array<mixed>
     */
    private static function getNeonSection(
        array $decoded,
        string $name,
    ): array
    {
        // The `!` suffix only prevents merging with a previous file, see NeonAdapter::process()
        $section = $decoded[$name] ?? $decoded[$name . '!'] ?? null;

        return is_array($section) ? $section : [];
    }

    /**
     * Converts the short form and the legacy keys as DefinitionSchema::normalize() does.
     * The tag `nette.inject` is extracted to the `injectTag` key, `inject` is a shortcut for it.
     *
     * @return array<mixed>
     */
    private static function normalizeDefinition(mixed $value): array
    {
        if ($value === null || $value === false) {
            return [];
        }

        if (!is_array($value) || isset($value[0], $value[1])) {
            return ['create' => $value];
        }

        $definition = [];

        foreach ($value as $key => $item) {
            $definition[is_string($key) ? self::removeReplaceSuffix($key) : $key] = $item;
        }

        if (isset($definition['factory']) && !isset($definition['create'])) {
            $definition['create'] = $definition['factory'];
            unset($definition['factory']);
        }

        if (isset($definition['class']) && !isset($definition['type']) && !isset($definition['imported'])) {
            $definition[isset($definition['create']) ? 'type' : 'create'] = $definition['class'];
            unset($definition['class']);
        }

        // Tags `tags!` replace the tags from a previous file
        if (isset($value['tags!'])) {
            $definition['injectTag'] = null;
        }

        foreach (is_array($definition['tags'] ?? null) ? $definition['tags'] : [] as $tag => $attributes) {
            if ($tag === 'nette.inject') {
                $definition['injectTag'] = (bool) $attributes;
            } elseif (is_int($tag) && $attributes === 'nette.inject') {
                $definition['injectTag'] = true;
            }
        }

        return $definition;
    }

    /**
     * Extracts NEON statements (entities) the DI container evaluates, the NeonAdapter converts them into DI statements:
     * - `Class(...)` creates the class instance (e.g. service arguments or extension configs like Sentry integrations)
     * - `Class::method(...)` calls the static method (e.g. service factory `- App\Registry::create()`)
     *
     * A service creator and a setup item can also be a callable without parentheses (`App\Registry::create`,
     * `[App\Registry, create]`), Nette DI wraps it into the same statement.
     *
     * The `parameters` section is skipped, statements there are evaluated only when the parameter is used.
     *
     * @return array{classes: list<class-string>, staticMethods: list<array{class-string, string}>}
     */
    public static function findStatementsInNeon(string $neonContent): array
    {
        $decoded = Neon::decode($neonContent);
        $result = ['classes' => [], 'staticMethods' => []];

        if (!is_array($decoded)) {
            return $result;
        }

        self::collectServiceCallables($decoded['services'] ?? null, $result);

        foreach (is_array($decoded['decorator'] ?? null) ? $decoded['decorator'] : [] as $decorator) {
            if (is_array($decorator)) {
                self::collectSetupCallables($decorator['setup'] ?? null, $result);
            }
        }

        unset($decoded['parameters'], $decoded['includes']);
        self::collectStatements($decoded, $result);

        return $result;
    }

    /**
     * @param array{classes: list<class-string>, staticMethods: list<array{class-string, string}>} $result
     */
    private static function collectServiceCallables(
        mixed $services,
        array &$result,
    ): void
    {
        if (!is_array($services)) {
            return;
        }

        foreach ($services as $service) {
            $creator = $service;

            // A definition with items 0 and 1 is the creator itself, see DefinitionSchema::normalize()
            if (is_array($service) && !isset($service[0], $service[1])) {
                if (($service['imported'] ?? null) === true) {
                    continue;
                }

                $creator = $service['create'] ?? $service['factory'] ?? null;
                self::collectSetupCallables($service['setup'] ?? null, $result);
            }

            $staticMethod = self::extractStaticMethod($creator);

            if ($staticMethod !== null) {
                $result['staticMethods'][] = $staticMethod;
            }
        }
    }

    /**
     * @param array{classes: list<class-string>, staticMethods: list<array{class-string, string}>} $result
     */
    private static function collectSetupCallables(
        mixed $setup,
        array &$result,
    ): void
    {
        if (!is_array($setup)) {
            return;
        }

        foreach ($setup as $item) {
            // An array setup item is `[$member => $value]`, not a callable
            $staticMethod = is_string($item) ? self::extractStaticMethod($item) : null;

            if ($staticMethod !== null) {
                $result['staticMethods'][] = $staticMethod;
            }
        }
    }

    /**
     * @return array{class-string, string}|null
     */
    private static function extractStaticMethod(mixed $callable): ?array
    {
        $parts = is_string($callable) ? explode('::', $callable, 2) : $callable;

        if (!is_array($parts) || count($parts) !== 2 || !isset($parts[0], $parts[1]) || !is_string($parts[0]) || !is_string($parts[1])) {
            return null;
        }

        $class = self::extractClassName($parts[0]);

        if ($class === null || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $parts[1]) !== 1) {
            return null;
        }

        return [$class, $parts[1]];
    }

    /**
     * @param array{classes: list<class-string>, staticMethods: list<array{class-string, string}>} $result
     */
    private static function collectStatements(
        mixed $value,
        array &$result,
    ): void
    {
        if ($value instanceof Entity) {
            if (is_string($value->value)) {
                $staticMethod = self::extractStaticMethod($value->value);

                if ($staticMethod !== null) {
                    $result['staticMethods'][] = $staticMethod;
                } else {
                    $class = self::extractClassName($value->value);

                    if ($class !== null) {
                        $result['classes'][] = $class;
                    }
                }
            }

            self::collectStatements($value->attributes, $result);
            return;
        }

        if (is_array($value)) {
            // Imported services are provided at runtime, not instantiated by the container
            if (($value['imported'] ?? null) === true) {
                return;
            }

            foreach ($value as $item) {
                self::collectStatements($item, $result);
            }
        }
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
        foreach ($this->getFactoryProductClasses($classReflection) as $productClass) {
            if ($this->reflectionProvider->hasClass($productClass)) {
                $this->markConstructorDeclaringClass($this->reflectionProvider->getClass($productClass));
            }
        }
    }

    /**
     * @return list<string>
     */
    private function getFactoryProductClasses(ClassReflection $factory): array
    {
        if (!$factory->isInterface() || !$factory->hasNativeMethod('create')) {
            return [];
        }

        $productClasses = [];

        foreach ($factory->getNativeMethod('create')->getVariants() as $variant) {
            foreach ($variant->getReturnType()->getObjectClassNames() as $returnedClass) {
                $productClasses[] = $returnedClass;
            }
        }

        return $productClasses;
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
