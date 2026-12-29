<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Provider;

use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

final class NetteUsageProviderTest extends PHPStanTestCase
{

    public function testContainerPathsCollectsServiceClasses(): void
    {
        $neonPath = __DIR__ . '/../Rule/data/providers/nette/services.neon';

        $provider = new NetteUsageProvider(
            self::getContainer()->getByType(ReflectionProvider::class),
            true,
            [$neonPath],
        );

        $providerReflection = new ReflectionClass(NetteUsageProvider::class);
        $serviceClassesReflection = $providerReflection->getProperty('serviceClasses');

        /** @var array<string, true> $serviceClasses */
        $serviceClasses = $serviceClassesReflection->getValue($provider);

        // every supported service-definition shape resolves to the instantiated class
        self::assertArrayHasKey('NetteContainerProvider\RegisteredScalar', $serviceClasses);
        self::assertArrayHasKey('NetteContainerProvider\RegisteredNamed', $serviceClasses);
        self::assertArrayHasKey('NetteContainerProvider\RegisteredEntity', $serviceClasses);
        self::assertArrayHasKey('NetteContainerProvider\RegisteredViaCreate', $serviceClasses);
        self::assertArrayHasKey('NetteContainerProvider\RegisteredViaFactoryKey', $serviceClasses);
        self::assertArrayHasKey('NetteContainerProvider\RegisteredViaClass', $serviceClasses);
        self::assertArrayHasKey('NetteContainerProvider\RegisteredViaType', $serviceClasses);

        // an inherited constructor is credited on the declaring ancestor, not the registered child
        self::assertArrayHasKey('NetteContainerProvider\ServiceParent', $serviceClasses);
        self::assertArrayNotHasKey('NetteContainerProvider\RegisteredChild', $serviceClasses);

        // a factory interface marks the constructor of its create() return type
        self::assertArrayHasKey('NetteContainerProvider\FactoryProduct', $serviceClasses);
        self::assertArrayNotHasKey('NetteContainerProvider\ProductFactory', $serviceClasses);

        // imported services and factory-call references are not instantiated by the container
        self::assertArrayNotHasKey('NetteContainerProvider\ImportedService', $serviceClasses);
    }

    /**
     * @param list<string> $expectedClasses
     */
    #[DataProvider('provideNeonShapes')]
    public function testFindServiceClassesInNeon(
        string $neon,
        array $expectedClasses,
    ): void
    {
        self::assertSame($expectedClasses, NetteUsageProvider::findServiceClassesInNeon($neon));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideNeonShapes(): iterable
    {
        yield 'scalar FQCN' => ["services:\n\t- Foo\\Bar", ['Foo\Bar']];
        yield 'leading backslash is trimmed' => ["services:\n\t- \\Foo\\Bar", ['Foo\Bar']];
        yield 'named entry' => ["services:\n\tname: Foo\\Bar", ['Foo\Bar']];
        yield 'entity with arguments' => ["services:\n\tname: Foo\\Bar(arg)", ['Foo\Bar']];
        yield 'create key' => ["services:\n\tname:\n\t\tcreate: Foo\\Bar", ['Foo\Bar']];
        yield 'create key with constructor arguments' => ["services:\n\tname:\n\t\tcreate: Foo\\Bar(@dep, 1)", ['Foo\Bar']];
        yield 'factory key' => ["services:\n\tname:\n\t\tfactory: Foo\\Bar", ['Foo\Bar']];
        yield 'class key' => ["services:\n\tname:\n\t\tclass: Foo\\Bar", ['Foo\Bar']];
        yield 'type key' => ["services:\n\tname:\n\t\ttype: Foo\\Bar", ['Foo\Bar']];
        yield 'implement key' => ["services:\n\tname:\n\t\timplement: Foo\\BarFactory", ['Foo\BarFactory']];
        yield 'create wins over type' => ["services:\n\tname:\n\t\tcreate: Foo\\Bar\n\t\ttype: Foo\\Baz", ['Foo\Bar']];

        yield 'imported: true is skipped' => ["services:\n\tname:\n\t\ttype: Foo\\Bar\n\t\timported: true", []];
        yield 'imported: yes is skipped' => ["services:\n\tname:\n\t\ttype: Foo\\Bar\n\t\timported: yes", []];
        yield 'static factory method call is skipped' => ["services:\n\tname:\n\t\tcreate: Foo\\Bar::create()", []];
        yield 'service factory method call is skipped' => ["services:\n\tname:\n\t\tcreate: @other::make()", []];
        yield 'callable array factory is skipped' => ["services:\n\tname:\n\t\tcreate: [Foo\\Bar, create]", []];
        yield 'service reference is skipped' => ["services:\n\tname: @other", []];
        yield 'no services block' => ['parameters:', []];
        yield 'empty services block' => ['services:', []];
    }

    /**
     * @param array<string, list<string>|null> $expectedClasses
     */
    #[DataProvider('provideNamedServices')]
    public function testFindNamedServiceClassesInNeon(
        string $neon,
        array $expectedClasses,
    ): void
    {
        self::assertSame($expectedClasses, NetteUsageProvider::findNamedServiceClassesInNeon($neon));
    }

    /**
     * @return iterable<string, array{string, array<string, list<string>|null>}>
     */
    public static function provideNamedServices(): iterable
    {
        yield 'named entries' => ["services:\n\tfoo: Foo\\Bar\n\tbaz:\n\t\tcreate: \\Foo\\Baz(1)", ['foo' => ['Foo\\Bar'], 'baz' => ['Foo\\Baz']]];
        yield 'dotted name' => ["services:\n\tfoo.bar: Foo\\Bar", ['foo.bar' => ['Foo\\Bar']]];
        yield 'name without merging' => ["services!:\n\tfoo!: Foo\\Bar", ['foo!' => ['Foo\\Bar']]];
        yield 'type and create' => ["services:\n\tfoo:\n\t\ttype: Foo\\Base\n\t\tcreate: Foo\\Bar", ['foo' => ['Foo\\Base', 'Foo\\Bar']]];
        yield 'type with factory' => ["services:\n\tfoo:\n\t\tcreate: @other::make()\n\t\ttype: Foo\\Bar", ['foo' => ['\\Foo\\Bar']]];
        yield 'class with factory' => ["services:\n\tfoo:\n\t\tfactory: Foo\\Bar::create\n\t\tclass: Foo\\Bar", ['foo' => ['\\Foo\\Bar']]];
        yield 'implement wins over create' => ["services:\n\tfoo:\n\t\timplement: Foo\\BarFactory\n\t\tcreate: Foo\\Bar", ['foo' => ['Foo\\BarFactory']]];
        yield 'imported service' => ["services:\n\tfoo:\n\t\ttype: Foo\\Bar\n\t\timported: true", ['foo' => ['\\Foo\\Bar']]];
        yield 'removed service' => ["services:\n\tfoo: false", ['foo' => null]];
        yield 'definition without class' => ["services:\n\tfoo:\n\t\tsetup:\n\t\t\t- setFoo", ['foo' => []]];
        yield 'key altering a service by type is skipped' => ["services:\n\t@Foo\\Bar:\n\t\tsetup:\n\t\t\t- setFoo", []];
        yield 'anonymous entries are skipped' => ["services:\n\t- Foo\\Bar", []];
        yield 'service factory without type' => ["services:\n\tfoo: @other::make()", ['foo' => ['other::make()']]];
        yield 'static factory without type' => ["services:\n\tfoo:\n\t\tcreate: Foo\\Bar::create", ['foo' => ['\\Foo\\Bar::create()']]];
        yield 'array callable without type' => ["services:\n\tfoo: [Foo\\Bar, create]", ['foo' => ['\\Foo\\Bar::create()']]];
        yield 'alias' => ["services:\n\tfoo: @other", ['foo' => ['@other']]];
        yield 'unresolvable class is skipped' => ["services:\n\tfoo: %foo%", ['foo' => []]];
        yield 'no services block' => ['parameters:', []];
    }

    /**
     * @param array{classes: list<string>, staticMethods: list<array{string, string}>, serviceMethods: list<array{string, string}>} $expected
     */
    #[DataProvider('provideNeonStatements')]
    public function testFindStatementsInNeon(
        string $neon,
        array $expected,
    ): void
    {
        self::assertSame($expected, NetteUsageProvider::findStatementsInNeon($neon));
    }

    /**
     * @return iterable<string, array{string, array{classes: list<string>, staticMethods: list<array{string, string}>, serviceMethods: list<array{string, string}>}}>
     */
    public static function provideNeonStatements(): iterable
    {
        yield 'static factory' => ["services:\n\t- Foo\\Bar::create()", ['classes' => [], 'staticMethods' => [['Foo\\Bar', 'create']], 'serviceMethods' => []]];
        yield 'static factory with leading backslash' => ["services:\n\tname:\n\t\tcreate: \\Foo\\Bar::create(1)", ['classes' => [], 'staticMethods' => [['Foo\\Bar', 'create']], 'serviceMethods' => []]];
        yield 'static factory without parentheses' => ["services:\n\t- Foo\\Bar::create", ['classes' => [], 'staticMethods' => [['Foo\\Bar', 'create']], 'serviceMethods' => []]];
        yield 'static factory in create without parentheses' => ["services:\n\tname:\n\t\tcreate: \\Foo\\Bar::create", ['classes' => [], 'staticMethods' => [['Foo\\Bar', 'create']], 'serviceMethods' => []]];
        yield 'static factory in legacy factory key' => ["services:\n\tname:\n\t\tfactory: Foo\\Bar::create", ['classes' => [], 'staticMethods' => [['Foo\\Bar', 'create']], 'serviceMethods' => []]];
        yield 'static factory as array callable' => ["services:\n\tname: [Foo\\Bar, create]", ['classes' => [], 'staticMethods' => [['Foo\\Bar', 'create']], 'serviceMethods' => []]];
        yield 'static factory in create as array callable' => ["services:\n\tname:\n\t\tcreate: [Foo\\Bar, create]", ['classes' => [], 'staticMethods' => [['Foo\\Bar', 'create']], 'serviceMethods' => []]];
        yield 'static setup without parentheses' => ["services:\n\tname:\n\t\ttype: Foo\\Bar\n\t\tsetup:\n\t\t\t- Foo\\Baz::register\n\t\t\t- setFoo\n\t\t\t- [Foo\\Baz, notCallable]", ['classes' => [], 'staticMethods' => [['Foo\\Baz', 'register']], 'serviceMethods' => [['name', 'setFoo']]]];
        yield 'static decorator setup without parentheses' => ["decorator:\n\tFoo\\Bar:\n\t\tsetup:\n\t\t\t- Foo\\Baz::register", ['classes' => [], 'staticMethods' => [['Foo\\Baz', 'register']], 'serviceMethods' => []]];
        yield 'imported service creator is skipped' => ["services:\n\tname:\n\t\tcreate: Foo\\Bar::create\n\t\timported: true", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => []]];
        yield 'callable string outside of services is skipped' => ["someExtension:\n\tcallback: Foo\\Bar::create", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => []]];
        yield 'service with statement argument' => ["services:\n\t- Foo\\Bar(Foo\\Baz())", ['classes' => ['Foo\\Bar', 'Foo\\Baz'], 'staticMethods' => [], 'serviceMethods' => []]];
        yield 'setup with statement argument' => ["services:\n\tname:\n\t\ttype: Foo\\Bar\n\t\tsetup:\n\t\t\t- add(Foo\\Baz())", ['classes' => ['Foo\\Baz'], 'staticMethods' => [], 'serviceMethods' => [['name', 'add']]]];
        yield 'extension config' => ["sentry:\n\tclient:\n\t\tintegrations:\n\t\t\t- Foo\\Integration(null)", ['classes' => ['Foo\\Integration'], 'staticMethods' => [], 'serviceMethods' => []]];
        yield 'service factory' => ["services:\n\tname:\n\t\tcreate: @other::make()", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['other', 'make']]]];
        yield 'service factory without parentheses' => ["services:\n\t- @other::make", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['other', 'make']]]];
        yield 'service factory as array callable' => ["services:\n\tname:\n\t\tcreate: [@other, make]", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['other', 'make']]]];
        yield 'service factory with dotted name' => ["services:\n\t- @nette.other::make()", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['nette.other', 'make']]]];
        yield 'typed service factory' => ["services:\n\t- @\\Foo\\Bar::make()", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['\\Foo\\Bar', 'make']]]];
        yield 'service setup' => ["services:\n\tname:\n\t\ttype: Foo\\Bar\n\t\tsetup:\n\t\t\t- @other::register\n\t\t\t- @other::registerWithArgument(@self)", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['other', 'register'], ['other', 'registerWithArgument']]]];
        yield 'service statement argument' => ["services:\n\t- Foo\\Bar(@other::make())", ['classes' => ['Foo\\Bar'], 'staticMethods' => [], 'serviceMethods' => [['other', 'make']]]];
        yield 'service statement in extension config' => ["someExtension:\n\tcallback: @other::make()", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['other', 'make']]]];
        yield 'service name with dash' => ["services:\n\t- @my-service::make()", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['my-service', 'make']]]];
        yield 'self setup' => ["services:\n\tname!:\n\t\ttype: Foo\\Bar\n\t\tsetup:\n\t\t\t- setFoo(1)\n\t\t\t- @self::setBar\n\t\t\t- setBaz: [1]\n\t\t\t- \$property: 1\n\t\t\t- Foo\\Baz()", ['classes' => ['Foo\\Baz'], 'staticMethods' => [], 'serviceMethods' => [['name', 'setFoo'], ['name', 'setBar'], ['name', 'setBaz']]]];
        yield 'self setup of anonymous service' => ["services:\n\t-\n\t\tcreate: Foo\\Bar\n\t\tsetup:\n\t\t\t- setFoo", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['\\Foo\\Bar', 'setFoo']]]];
        yield 'self setup of anonymous service from factory' => ["services:\n\t-\n\t\tcreate: @other::make()\n\t\tsetup:\n\t\t\t- setFoo", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['other::make()', 'setFoo'], ['other', 'make']]]];
        yield 'self setup of service altered by type' => ["services:\n\t@Foo\\Bar:\n\t\tsetup:\n\t\t\t- setFoo\n\t\t\t- @self::setBar", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['\\Foo\\Bar', 'setFoo'], ['\\Foo\\Bar', 'setBar']]]];
        yield 'self setup of service altered by type without merging' => ["services:\n\t@Foo\\Bar!:\n\t\tsetup:\n\t\t\t- setFoo", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['\\Foo\\Bar', 'setFoo']]]];
        yield 'self setup of generated factory' => ["services:\n\tname:\n\t\timplement: Foo\\BarFactory\n\t\tcreate: Foo\\Bar\n\t\tsetup:\n\t\t\t- setFoo\n\t\t\t- @self::setBar", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['\\Foo\\Bar', 'setFoo'], ['\\Foo\\Bar', 'setBar']]]];
        yield 'self setup of generated factory with type' => ["services:\n\tname:\n\t\timplement: Foo\\BarFactory\n\t\ttype: Foo\\Bar\n\t\tsetup:\n\t\t\t- setFoo", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['\\Foo\\Bar', 'setFoo']]]];
        yield 'self setup of generated factory without product class' => ["services:\n\tname:\n\t\timplement: Foo\\BarFactory\n\t\tsetup:\n\t\t\t- setFoo", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['\\Foo\\BarFactory::create()', 'setFoo']]]];
        yield 'self setup of generated factory with product from factory call' => ["services:\n\tname:\n\t\timplement: Foo\\BarFactory\n\t\tcreate: Foo\\Baz::make()\n\t\tsetup:\n\t\t\t- setFoo", ['classes' => [], 'staticMethods' => [['Foo\\Baz', 'make']], 'serviceMethods' => [['\\Foo\\BarFactory::create()', 'setFoo']]]];
        yield 'self setup of anonymous generated factory' => ["services:\n\t-\n\t\timplement: Foo\\BarFactory\n\t\tsetup:\n\t\t\t- setFoo", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['\\Foo\\BarFactory::create()', 'setFoo']]]];
        yield 'self setup of decorator' => ["decorator:\n\tFoo\\Bar:\n\t\tsetup:\n\t\t\t- setFoo\n\t\t\t- @other::register(@self)", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['\\Foo\\Bar', 'setFoo'], ['other', 'register']]]];
        yield 'keys without merging' => ["services!:\n\tname:\n\t\tcreate!: Foo\\Bar::make\n\t\tsetup!:\n\t\t\t- setFoo(1)\ndecorator!:\n\tFoo\\Baz:\n\t\tsetup!:\n\t\t\t- setBaz", ['classes' => [], 'staticMethods' => [['Foo\\Bar', 'make']], 'serviceMethods' => [['name', 'setFoo'], ['\\Foo\\Baz', 'setBaz']]]];
        yield 'array callable with arguments' => ["services:\n\tname:\n\t\tcreate: [@other, make](1)\n\t\tsetup:\n\t\t\t- [@self, setFoo](1)", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['name', 'setFoo'], ['other', 'make']]]];
        yield 'static factory in legacy class key' => ["services:\n\tname:\n\t\tclass: Foo\\Bar::create", ['classes' => [], 'staticMethods' => [['Foo\\Bar', 'create']], 'serviceMethods' => []]];
        yield 'self in setup arguments' => ["services:\n\tname:\n\t\ttype: Foo\\Bar\n\t\tsetup:\n\t\t\t- setFoo(@self::getFoo())\n\t\t\t- setBar: [@self::getBar()]", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['name', 'setFoo'], ['name', 'getFoo'], ['name', 'setBar'], ['name', 'getBar']]]];
        yield 'self in setup chain' => ["services:\n\tname:\n\t\ttype: Foo\\Bar\n\t\tsetup:\n\t\t\t- @self::getFoo()::init()", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => [['name', 'getFoo']]]];
        yield 'self outside of setup is skipped' => ["services:\n\t- Foo\\Bar(@self::make())", ['classes' => ['Foo\\Bar'], 'staticMethods' => [], 'serviceMethods' => []]];
        yield 'service callable outside of services is skipped' => ["someExtension:\n\tcallback: [@other, make]", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => []]];
        yield 'service reference without method is skipped' => ["services:\n\t- Foo\\Bar(@other)", ['classes' => ['Foo\\Bar'], 'staticMethods' => [], 'serviceMethods' => []]];
        yield 'imported service is skipped' => ["services:\n\tname:\n\t\ttype: Foo\\Bar\n\t\targuments: [Foo\\Baz()]\n\t\timported: true", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => []]];
        yield 'parameters are skipped' => ["parameters:\n\tfoo: Foo\\Bar()", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => []]];
        yield 'plain strings are skipped' => ["services:\n\t- Foo\\Bar", ['classes' => [], 'staticMethods' => [], 'serviceMethods' => []]];
    }

}
