# Dead code detector for PHP

[PHPStan](https://phpstan.org/) extension to find unused PHP code in your project with ease!

## Summary:

- ✅ **PHPStan** extension
- ♻️ **Dead cycles** detection
- 🔗 **Transitive dead** member detection
- 🧪 **Dead tested code** detection
- 🧹 **Automatic removal** of unused code
- 📚 **Popular libraries** support
- ✨ **Customizable** usage providers

## Installation:

```sh
composer require --dev shipmonk/dead-code-detector
```

Use [official extension-installer](https://phpstan.org/user-guide/extension-library#installing-extensions) or just load the rules:

```neon
# phpstan.neon.dist
includes:
    - vendor/shipmonk/dead-code-detector/rules.neon
```

## Usage:

```sh
$ vendor/bin/phpstan
```

> [!NOTE]
> Make sure you analyse whole codebase (e.g. both `src` and `tests`) so that all usages are found.

## Slides:
Check out the recording and slides from TechMeetup Conference (2025) about this package:
- 🎬 [Recording on YouTube](https://youtu.be/-cf1RbsCwnY?si=lXHI-HXbSowT_skv)
- 📋 [Presentation on Google Slides](https://docs.google.com/presentation/d/1wyi-zWKC80jk-z8QqNXsZ1mK4HpxPa5J6kO69UFC-rI/edit?usp=sharing)

## Detected class members:
All dead class member types are detected by default, you can disable some if needed:

```neon
parameters:
    shipmonkDeadCode:
        detect:
            deadMethods: true
            deadConstants: true
            deadEnumCases: true
            deadProperties:
                neverRead: true
                neverWritten: true
```

## Dead classes:
The detection of dead classes, interfaces and enums is experimental. It is disabled by default:

```neon
parameters:
    shipmonkDeadCode:
        detect:
            deadClasses: true
```

- A class is used when used code refers to it: type hint, PHPDoc type, `new`, static access, `instanceof`, `catch`, attribute, `extends`, `implements` or a string with its full name.
- A class is also used when a usage provider knows that a framework loads it, e.g. a service in the Symfony container or a PHPUnit test case.
- A usage of a member uses its class too. This does not apply to a call over an ancestor type or over an unknown type.
- A class that only dead code refers to is transitively dead. The members of a dead class are dead too.
- The error identifier is `shipmonk.deadClass`.

```php
abstract class Event
{
    abstract public function getName(): string;
}

class OrderCreated extends Event // error: Unused class OrderCreated
{
    public function getName(): string // called over Event, but no code creates OrderCreated
    {
        return 'order.created';
    }
}

function dispatch(Event $event): void
{
    echo $event->getName();
}
```

Limitations:
- Unused traits are not reported. PHPStan reports those natively.
- The `removeDeadCode` formatter removes a dead class, and it deletes the file when no other code remains in it.
- If your framework finds classes on its own (e.g. by a directory scan), [tell the detector](#customization) with `shouldMarkClassAsUsed()`.

## Supported libraries:

#### Symfony:
- Calls made by DIC over your services (constructors, calls, factory methods), requires either of those:
   - [`phpstan/phpstan-symfony`](https://github.com/phpstan/phpstan-symfony) with `containerXmlPath`
   - `shipmonkDeadCode.usageProviders.symfony.containerXmlPaths` configured
- `#[AsEventListener]`, `#[AsMessageHandler]`, `#[AsController]`, `#[AsCommand]`
- `#[Assert\Callback]`, `#[Interact]`, `#[Route]`, `#[Required]` (methods and properties)
- `#[AsSchedule]`, `#[AsCronTask]`, `#[AsPeriodicTask]`
- `#[AutoconfigureTag('doctrine.event_listener')]`, `#[Autoconfigure(constructor:)]`, `#[Autoconfigure(calls:)]`, `#[AutowireCallable]`
- `defaultIndexMethod` and `defaultPriorityMethod` in `#[AutowireLocator]`, `#[AutowireIterator]`, `#[TaggedIterator]`, `#[TaggedLocator]`
- implicit `getDefaultPriority` of services in `#[AutowireIterator]` and `#[TaggedIterator]`
- Workflow event listener attributes: `#[AsAnnounceListener]`, ...
- `EventSubscriberInterface::getSubscribedEvents`
- `onKernelResponse`, `onKernelRequest`, etc
- `!php/const` and `!php/enum` references in `config` yamls
- Symfony UX: `#[AsTwigComponent]`/`#[AsLiveComponent]` (constructor, `mount()`), `#[LiveProp]`, `#[LiveAction]`, `#[LiveListener]`, lifecycle hooks

#### Doctrine:
- `#[AsEntityListener]`, `#[AsDoctrineListener]` attribute
- `doctrine.event_listener` tags in the Symfony container XML
- `Doctrine\ORM\Events::*` events, `Doctrine\Common\EventSubscriber` methods
- `repositoryMethod` in `#[UniqueEntity]` attribute
- lifecycle event attributes `#[PreFlush]`, `#[PostLoad]`, ...
- enums in `#[Column(enumType: UserStatus::class)]`
- constructors of classes created by the DQL `NEW` operator (needs [phpstan-doctrine](https://github.com/phpstan/phpstan-doctrine) with `objectManagerLoader`)

#### PHPUnit:
- **data provider methods**
- `testXxx` methods
- annotations like `@test`, `@before`, `@afterClass` etc
- attributes like `#[Test]`, `#[Before]`, `#[AfterClass]` etc

#### PhpBench:
- `benchXxx` methods
- `#[BeforeMethods]`, `#[AfterMethods]` attributes
- `#[ParamProviders]` attribute for param provider methods

#### Behat:
- context class constructors
- step definitions via annotations (`@Given`, `@When`, `@Then`) or attributes (`#[Given]`, `#[When]`, `#[Then]`)
- hooks via annotations (`@BeforeScenario`, `@AfterScenario`, etc.) or attributes (`#[BeforeScenario]`, `#[AfterScenario]`, etc.)
- transformations via `@Transform` or `#[Transform]`

#### PHPStan:
- constructor calls for DIC services (rules, extensions, ...)

#### PHPat:
- architecture test methods (`test*` or `#[TestRule]`) of classes registered via the `phpat.test` service tag

#### Nette:
- `handleXxx`, `renderXxx`, `actionXxx`, `injectXxx`, `createComponentXxx`
- `SmartObject` magic calls for `@property` annotations
- constructors of classes instantiated by the DI container, when `shipmonkDeadCode.usageProviders.nette.containerNeonPaths` is configured (requires `nette/neon`)
  - including statements like `App\Foo()` in service arguments and extension configs, and static factories like `App\Foo::create()`, `App\Foo::create` or `[App\Foo, create]`

#### Latte:
- View objects passed as parameters to Latte templates (including transitively referenced ones)
  - Passed in an array to `Latte\Engine::render()`, `renderToString()`, `createTemplate()`
  - Passed to Nette `Template::render()`, `renderToString()`, `add()`, `setParameters()` or assigned via `$template->foo = $viewModel` (also `$template->foo[] = $viewModel` and `??=`)
- Public properties of a parameters object passed to `Latte\Engine::render()`, `renderToString()` and of typed templates extending `Nette\Bridges\ApplicationLatte\Template`
  - Latte exposes only the properties of such object to the template, so its other methods are not marked as used
- Properties `$user`, `$baseUrl`, `$basePath`, `$flashes`, `$control`, `$presenter` of typed templates are marked as written, because Nette fills them
- `#[TemplateFilter]`, `#[TemplateFunction]` methods

#### Nette Tester:
- `test*` methods, `setUp`/`tearDown`, `@dataProvider` methods in `Tester\TestCase` subclasses

#### Laravel:
- Route registration — `Route::get/post/put/...()`, `resource()`, `apiResource()` with callable, string (`Controller@method`), and invokable syntax
- Event listeners — `Event::listen()`, `Event::subscribe()`, `EventServiceProvider::$listen` and `$subscribe`, auto-discovered listeners (`handle*`/`__invoke` with typed first param)
- Scheduled jobs — `Schedule::job()`
- Gates & policies — `Gate::define()`, `Gate::policy()`, `$this->authorize()` with automatic policy class resolution
- Real-time facades — `\Facades\...` static calls mapped to the underlying class
- Console commands, jobs, service providers, middleware, notifications, form requests, mailables, broadcast events, JSON resources, notifiable routing
- Test cases — `setUp{Trait}`/`tearDown{Trait}` hooks called by `setUpTraits()`, database settings read via `property_exists()` (`connectionsToTransact`, `seeder`, ...)

#### Eloquent:
- Model methods — constructor, `boot`, `booted`, `casts`, `newFactory`, query scopes, relationships, attribute accessors (modern + legacy)
- Observers — `Model::observe()` + `#[ObservedBy]` attribute
- Factories (`definition`, `configure`), seeders (`run`), migrations (`up`, `down`)

#### Twig:
- View objects passed as parameters to twig templates (including transitively referenced ones)
  - Passed to `$controller->render('my.twig', ['param' => $viewModel])`,
  - Returned from `#[Template]` controller methods
  - Rendered via `Twig\Environment::render()` and similar
- `#[AsTwigFilter]`, `#[AsTwigFunction]`, `#[AsTwigTest]`
- `new TwigFilter(..., callback)`, `new TwigFunction(..., callback)`, `new TwigTest(..., callback)`

All those libraries are autoenabled when found within your composer dependencies.
If you want to force enable/disable some of them, you can:

```neon
parameters:
    shipmonkDeadCode:
        usageProviders:
            phpunit:
                enabled: true
```

## Generic usage providers:

#### Reflection:
- Any property, enum, constant or method accessed via `ReflectionClass` is detected as used
  - e.g. `$reflection->getConstructor()`, `$reflection->getConstant('NAME')`, `$reflection->getMethods()`, `$reflection->getCases()`...

#### Vendor:
- Any overridden method that originates in `vendor` or in a PHAR (e.g. `phpstan.phar` placed outside of `vendor`) is not reported as dead
  - e.g. implementing `Psr\Log\LoggerInterface::log` is automatically considered used

#### Builtin:
- Any overridden method that originates from PHP core or extensions is not reported as dead
  - e.g. implementing `IteratorAggregate::getIterator` is automatically considered used

#### Enum:
- Detects usages caused by `BackedEnum::from`, `BackedEnum::tryFrom` and `UnitEnum::cases`

#### StreamWrapper:
- Detects usages caused by `stream_wrapper_register`

#### Composer:
- Detects static methods referenced as PHP callbacks in `scripts` section of `composer.json`
  - e.g. `"post-install-cmd": "MyVendor\\MyClass::postInstall"`
  - `composer.json` is autodetected, but you can point it elsewhere via `shipmonkDeadCode.usageProviders.composer.composerJsonPath`

Those providers are enabled by default, but you can disable them if needed.

## Excluding usages in tests:
- By default, all usages within scanned paths can mark members as used
- But that might not be desirable if class declared in `src` is **only used in `tests`**
- You can exclude those usages by enabling `tests` usage excluder:
  - This **will not disable analysis for tests** as only usages of src-defined classes will be excluded

```neon
parameters:
    shipmonkDeadCode:
        usageExcluders:
            tests:
                enabled: true
                devPaths: # optional, autodetects from autoload-dev sections of composer.json when omitted; entries may contain * globs (like Composer classmap paths)
                    - %currentWorkingDirectory%/tests
```

With such setup, members used only in tests will be reported with corresponding message, e.g:

```
Unused AddressValidator::isValidPostalCode (all usages excluded by tests excluder)
```

> [!TIP]
> **We recommend enabling this excluder for all projects.**


## Customization:
- If your application does some magic calls unknown to this library, you can implement your own usage provider.
- Just tag it with `shipmonk.deadCode.memberUsageProvider` and implement `ShipMonk\PHPStan\DeadCode\Provider\MemberUsageProvider`

```neon
services:
    -
        class: App\ApiOutputUsageProvider
        tags:
            - shipmonk.deadCode.memberUsageProvider
```

### Reflection-based customization:
- For simple reflection usecases, you can just extend `ShipMonk\PHPStan\DeadCode\Provider\ReflectionBasedMemberUsageProvider`:

```php

use ApiPlatform\Metadata\ApiResource;
use ReflectionMethod;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;
use ShipMonk\PHPStan\DeadCode\Provider\ReflectionBasedMemberUsageProvider;

class ApiPlatformUsageProvider extends ReflectionBasedMemberUsageProvider
{

    public function shouldMarkMethodAsUsed(ReflectionMethod $method): ?VirtualUsageData
    {
        if ($method->getDeclaringClass()->getAttributes(ApiResource::class) !== []) {
            return VirtualUsageData::withNote('Probably called by API Platform serializer');
        }
        return null;
    }

}
```

- A usage from a provider also keeps the class of the member alive.
- When the framework calls the member only on objects that other code creates, add `->onlyIfClassIsUsed()`. The class then needs another usage to be alive:

```php
public function shouldMarkMethodAsUsed(ReflectionMethod $method): ?VirtualUsageData
{
    if ($method->getDeclaringClass()->implementsInterface(ApiOutput::class)) {
        return VirtualUsageData::withNote('Called by serializer')->onlyIfClassIsUsed();
    }
    return null;
}
```

- To keep a class alive without any member, implement `shouldMarkClassAsUsed(ReflectionClass $class): ?VirtualUsageData`.

### AST-based customization:
- For more complex usecases that are deducible only from AST, you just stick with raw `MemberUsageProvider` interface.
- Here is simplified example how to emit `User::__construct` usage in following PHP snippet:

```php
function test(SerializerInterface $serializer): User {
    return $serializer->deserialize('{"name": "John"}', User::class, 'json');
}
```

```php
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use ReflectionMethod;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Provider\MemberUsageProvider;
use Symfony\Component\Serializer\SerializerInterface;

class DeserializationUsageProvider implements MemberUsageProvider
{

    public function __construct(
        private UsageOriginDetector $originDetector,
    ) {}

    /**
     * @return list<ClassMemberUsage>
     */
    public function getUsages(Node $node, Scope $scope): array
    {
        if (!$node instanceof MethodCall) {
            return [];
        }

        if (
            // our deserialization calls constructor
            $scope->getType($node->var)->getObjectClassNames() === [SerializerInterface::class] &&
            $node->name->toString() === 'deserialize'
        ) {
            $secondArgument = $node->getArgs()[1]->value;
            $serializedClass = $scope->getType($secondArgument)->getConstantStrings()[0];

            // record the place it was called from (needed for proper transitive dead code elimination)
            $usageOrigin = UsageOrigin::createRegular($node, $scope);

            // record the hidden constructor call
            $constructorRef = new ClassMethodRef($serializedClass->getValue(), '__construct', possibleDescendant: false);

            return [new ClassMethodUsage($usageOrigin, $constructorRef)];
        }

        return [];
    }

}
```

### Excluding usages:

You can exclude any usage based on custom logic, just implement `MemberUsageExcluder` and register it with `shipmonk.deadCode.memberUsageExcluder` tag:

```php

use ShipMonk\PHPStan\DeadCode\Excluder\MemberUsageExcluder;

class MyUsageExcluder implements MemberUsageExcluder
{

    public function shouldExclude(ClassMemberUsage $usage, Node $node, Scope $scope): bool
    {
        // ...
    }

}
```

```neon
# phpstan.neon.dist
services:
    -
        class: App\MyUsageExcluder
        tags:
            - shipmonk.deadCode.memberUsageExcluder
```

The same interface is used for exclusion of test-only usages, see above.

With `detect.deadClasses` enabled, `MemberUsageExcluder` receives only usages of members. To exclude also usages of classes themselves (type hints, `instanceof`, `X::class`, ...), implement `ClassUsageExcluder`. It extends `MemberUsageExcluder` and uses the same tag.

> [!NOTE]
> Excluders are called **after** providers.

## Dead cycles & transitively dead methods
- This library automatically detects dead cycles and transitively dead methods (methods that are only called from dead methods)
- By default, it reports only the first dead method in the subtree and the rest as a tip:

```
 ------ ------------------------------------------------------------------------
  Line   src/App/Facade/UserFacade.php
 ------ ------------------------------------------------------------------------
  26     Unused App\Facade\UserFacade::updateUserAddress
         🪪  shipmonk.deadMethod
         💡 Thus App\Entity\User::updateAddress is transitively also unused
         💡 Thus App\Entity\Address::setPostalCode is transitively also unused
         💡 Thus App\Entity\Address::setCountry is transitively also unused
         💡 Thus App\Entity\Address::setStreet is transitively also unused
         💡 Thus App\Entity\Address::MAX_STREET_CHARS is transitively also unused
 ------ ------------------------------------------------------------------------
```

- If you want to report all dead methods individually, you can enable it in your `phpstan.neon.dist`:

```neon
parameters:
    shipmonkDeadCode:
        reportTransitivelyDeadMethodAsSeparateError: true
```

## Automatic removal of dead code
- If you are sure that the reported methods are dead, you can automatically remove them by running PHPStan with `removeDeadCode` error format:

```bash
vendor/bin/phpstan analyse --error-format removeDeadCode
```

```diff
class UserFacade
{
-    public const TRANSITIVELY_DEAD = 1;
-
-    public function deadMethod(): void
-    {
-        echo self::TRANSITIVELY_DEAD;
-    }
}
```

- If you are excluding tests usages (see above), this will not cause the related tests to be removed alongside.
  - But you will see all those kept usages in output (with links to your IDE if you set up `editorUrl` [parameter](https://phpstan.org/user-guide/output-format#opening-file-in-an-editor))

```txt
 • Removed method UserFacade::deadMethod
   ! Excluded usage at tests/User/UserFacadeTest.php:241 left intact
```

- Also, removing dead properties currently only removes its definition (leaving all write usages as is).


## Calls over unknown types
- In order to prevent false positives, we support even calls over unknown types (e.g. `$unknown->method()`) by marking all methods named `method` as used
  - Such behaviour might not be desired for strictly typed codebases, because e.g. single `new $unknown()` will mark all constructors as used
  - The same applies to constant fetches over unknown types (e.g. `$unknown::CONSTANT`)
  - Thus, you can disable this feature in your `phpstan.neon.dist` by excluding such usages:

```neon
parameters:
    shipmonkDeadCode:
        usageExcluders:
            usageOverMixed:
                enabled: true
```

- If you want to check how many of those cases are present in your codebase, you can run PHPStan analysis with `-vvv` and you will see some diagnostics:

```
Found 2 usages over unknown type:
 • setCountry method, for example in App\Entity\User::updateAddress
 • setStreet method, for example in App\Entity\User::updateAddress
```

## Access of unknown member
- In order to prevent false positives, we support even calls of unknown methods (e.g. `$class->$unknown()`) by marking all possible methods as used
- If we find unknown call over unknown type (e.g. `$unknownClass->$unknownMethod()`), we ignore such usage (as it would mark all methods in codebase as used) and show warning in debug verbosity (`-vvv`)
- Note that some calls over `ReflectionClass` also emit unknown method calls:

```php
/** @var ReflectionClass<Foo> $reflection */
$methods = $reflection->getMethods(); // all Foo methods are used here
```

- All that applies even to constants and properties.


## Limitations:
- Methods of anonymous classes are never reported as dead ([PHPStan limitation](https://github.com/phpstan/phpstan/issues/8410))
- Abstract trait methods are never reported as dead
- Most magic methods (e.g. `__get`, `__set` etc) are never reported as dead
    - Only supported are: `__construct`, `__clone`

### Other problematic cases:

#### Constructors:
- For symfony apps & PHPStan extensions, we simplify the detection by assuming all DIC classes have used constructor.
- For other apps, you may get false-positives if services are created magically.
  - To avoid those, you can easily disable constructor analysis with single ignore:

```neon
parameters:
    ignoreErrors:
        - '#^Unused .*?::__construct$#'
```

#### Private constructors:
- Those are never reported as dead as those are often used to deny class instantiation
  - This applies only to constructors without any parameters

#### Serialization:
- Properties/enum cases read only through serialization (e.g. public properties serialized to JSON response) may be reported as `neverRead`
- Custom serialization/deserialization logic needs to be handled via [custom usage providers](#customization)
  - For example, if your API output objects implement a common interface, use simple:

```php
use ReflectionProperty;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;
use ShipMonk\PHPStan\DeadCode\Provider\ReflectionBasedMemberUsageProvider;

class ApiOutputPropertyUsageProvider extends ReflectionBasedMemberUsageProvider
{
    protected function shouldMarkPropertyAsRead(ReflectionProperty $property): ?VirtualUsageData
    {
        if ($property->getDeclaringClass()->implementsInterface(ApiOutput::class)) {
            return VirtualUsageData::withNote('Used upon JSON serialization');
        }

        return null;
    }
}
```

  - If you can detect such usages only by e.g. `Controller` return value, use AST-based provider
    - You can inspire by [Twig Provider](src/Provider/TwigUsageProvider.php#L283) which does a very similar thing

#### Interface methods:
- If you never call interface method over the interface, but only over its implementors, it gets reported as dead
  - The same applies for abstract methods
- But you may want to keep the interface method to force some unification across implementors
  - The easiest way to ignore it is via custom `MemberUsageProvider`:

```php
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;
use ShipMonk\PHPStan\DeadCode\Provider\ReflectionBasedMemberUsageProvider;

class IgnoreDeadInterfaceUsageProvider extends ReflectionBasedMemberUsageProvider
{
    public function shouldMarkMethodAsUsed(ReflectionMethod $method): ?VirtualUsageData
    {
        if ($method->getDeclaringClass()->isInterface()) {
            return VirtualUsageData::withNote('Interface method, kept for unification even when possibly unused');
        }

        return null;
    }
}
```

## Debugging:
- If you want to see how dead code detector evaluated usages of certain member, you do the following:

```neon
parameters:
    shipmonkDeadCode:
        debug:
            usagesOf:
                - App\User\Entity\Address::__construct
```

Then, run PHPStan with `-vvv` CLI option and you will see the output like this:

```txt
App\User\Entity\Address::__construct
|
| Marked as alive by:
| entry virtual usage from ShipMonk\PHPStan\DeadCode\Provider\SymfonyUsageProvider
|   calls App\User\RegisterUserController::__invoke:36
|     calls App\User\UserFacade::registerUser:142
|       calls App\User\Entity\Address::__construct
|
| Found 2 usages:
|  • src/User/UserFacade.php:142
|  • tests/User/Entity/AddressTest.php:64 - excluded by tests excluder
```

To debug a class itself, use its name without a member (e.g. `App\User\Entity\Address`).

If you set up `editorUrl` [parameter](https://phpstan.org/user-guide/output-format#opening-file-in-an-editor), you can click on the usages to open it in your IDE.

> [!TIP]
> You can change the list of debug references without affecting result cache, so rerun is instant!

## Usage in libraries:
- Libraries typically contain public api, that is unused
  - If you mark such methods with `@api` phpdoc, those will be considered entrypoints
  - You can also mark whole class or interface with `@api` to mark all its methods as entrypoints

## Running PHPStan partial analysis:
- Dead code detection can be reliable executed only on full codebase, thus it gets autodisabled during partial analysis (when only files are passed to PHPStan analysis)
  - PHPStan does not report the inline ignores of dead code errors (e.g. `// @phpstan-ignore shipmonk.deadMethod`) as unmatched in such analysis

## Future scope:
- Dead class detection
- Dead parameters detection
- Useless public/protected visibility

## Contributing
- Check your code by `composer check`
- Autofix coding-style by `composer fix:cs`
- All functionality must be tested

### Which libraries we support

DCD has built-in support only for **core** libraries:

- Frameworks, for example Symfony, Laravel and Nette.
- First-party packages of a framework. These are packages that the framework publishes under its own Packagist vendor name, for example `symfony/*`, `illuminate/*` and `nette/*`.
- Standalone libraries and tools that do not build on a framework, if they have millions of installs on Packagist. For example Doctrine, Twig, PHPUnit and phpat.

For other libraries, write a [custom usage provider](#customization) or publish it as a PHPStan extension.

## Supported PHP versions
- `0.x` — PHP 7.4 - 8.5
- `1.x` — PHP 8.1+
