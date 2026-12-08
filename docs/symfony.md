# Symfony

The provider marks the class members that Symfony calls, reads or writes without a visible usage in your code as used.

- **Provider:** [`SymfonyUsageProvider`](../src/Provider/SymfonyUsageProvider.php)
- **Enabled:** automatically, when a Composer package with the `symfony/` name prefix is installed
- **Config key:** `shipmonkDeadCode.usageProviders.symfony`

## Configuration

```neon
parameters:
    shipmonkDeadCode:
        usageProviders:
            symfony:
                enabled: null # null = autodetect, true / false = force
                configDir: null # null = autodetect
                containerXmlPaths: [] # empty = use containerXmlPath of phpstan-symfony
```

### `containerXmlPaths`

- A list of paths to the dumped container XML files, for example `var/cache/dev/App_KernelDevDebugContainer.xml`.
- The provider reads all files in the list. The [DI container](#di-container) rules need them. The [tagged services](#tagged-services) rules use them to resolve a tag to classes.
- When the list is empty, the provider uses the `symfony.containerXmlPath` parameter of [`phpstan/phpstan-symfony`](https://github.com/phpstan/phpstan-symfony), if you set it.
- When the list is not empty, the provider ignores that parameter.
- The analysis fails when a file does not exist, is not valid XML or does not contain `<services>` with `<service>` elements.
- PHPStan does not expand a relative path in this list. The provider reads it relative to the current working directory. Use an absolute path or `%currentWorkingDirectory%`.

### `configDir`

- The directory with your YAML config files. The provider scans it recursively for [`!php/const` and `!php/enum`](#yaml-config) references.
- The default is the `config` directory next to the Composer `vendor` directory, if it exists.
- The autodetection works only when exactly one Composer autoloader outside a PHAR is registered.
- PHPStan resolves a relative path against the directory of the neon file that contains it.
- The analysis fails when you set a path that is not a directory.

## Detected usages

### DI container

These rules need a container XML. For each `<service>` element, the provider marks:

- The constructor of the class in the `class` attribute. If the service has the `constructor` attribute, the provider marks that method instead.
- The method of each `<call method="...">` element.
- The method of each `<factory method="...">` element. The class comes from its `class` attribute, or from the service that its `service` attribute references.
- The method with the name of the event, for each `<tag name="doctrine.event_listener" event="...">` element.

```xml
<service id="App\Mailer" class="App\Mailer">                    <!-- App\Mailer::__construct is used -->
    <call method="setLogger"/>                                  <!-- App\Mailer::setLogger is used -->
</service>
<service id="App\Report" class="App\Report">
    <factory service="App\ReportFactory" method="create"/>      <!-- App\ReportFactory::create is used -->
</service>
<service id="App\AuditListener" class="App\AuditListener">
    <tag name="doctrine.event_listener" event="postPersist"/>   <!-- App\AuditListener::postPersist is used -->
</service>
```

- If the class inherits the method, the provider marks the method of the parent class.
- The provider skips a service that the container does not create: a service with `abstract="true"`, with `synthetic="true"`, or with the `container.error` or `container.excluded` tag.

### DI attributes

- `#[Required]` on a method marks the method as used. `#[Required]` on a property marks the property as written.
- `#[Autoconfigure(constructor: 'create')]` on a class marks the named constructor as used.
- `#[Autoconfigure(calls: [['setLogger']])]` on a class marks the called methods as used. The `[['setLogger' => ['@logger']]]` format also works.
- `#[AutowireCallable(service: Foo::class, method: 'handle')]` on a parameter marks `Foo::handle` as used. Without `method`, it marks `Foo::__invoke`.
- The constructor of a class that extends `Symfony\Component\HttpKernel\Bundle\Bundle` is used.

### Tagged services

The provider reads `#[AutowireIterator]`, `#[TaggedIterator]`, `#[TaggedLocator]` and `#[AutowireLocator]` on method parameters.

It resolves the `tag` argument to classes:

- If a container XML has services with this tag, it uses the classes of those services.
- If not, it uses the value as a class name. This fits a tag that is an interface name.

For `#[AutowireLocator]`, the `services` argument is such a tag or an array of class names.

On these classes and on their descendants, the provider marks:

- The methods from the `defaultIndexMethod` and `defaultPriorityMethod` arguments.
- The `getDefaultPriority` method, for `#[AutowireIterator]` and `#[TaggedIterator]` that have no `defaultPriorityMethod` and no `indexAttribute`.

```php
public function __construct(
    #[AutowireIterator('app.handler', defaultIndexMethod: 'getKey')]
    iterable $handlers, // getKey() and getDefaultPriority() of the app.handler services are used
) {}
```

### Event listeners and subscribers

- `#[AsEventListener]` on a method marks the method as used.
- `#[AsEventListener]` on a class marks all methods that the class declares as used.
- In both cases, the provider marks the constructor of the class as used.
- Workflow attributes on a method mark the method as used: `#[AsAnnounceListener]`, `#[AsCompletedListener]`, `#[AsEnterListener]`, `#[AsEnteredListener]`, `#[AsGuardListener]`, `#[AsLeaveListener]`, `#[AsTransitionListener]`.
- In a class that implements `EventSubscriberInterface`, the provider reads the array that `getSubscribedEvents()` returns. It marks the listener methods of that class and of its descendants as used.

```php
final class OrderSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            OrderPlaced::class => 'onPlaced', // onPlaced is used
            OrderPaid::class => ['onPaid', 10], // onPaid is used
            OrderShipped::class => [['notify', 0], ['archive', -10]], // notify and archive are used
        ];
    }
}
```

The provider also marks methods with the conventional listener names as used, in all classes:

- `onKernelRequest`, `onKernelException`, `onKernelController`, `onKernelControllerArguments`, `onKernelView`, `onKernelResponse`, `onKernelFinishRequest`, `onKernelTerminate`
- `onConsoleError`, `onConsoleCommand`, `onConsoleSignal`, `onConsoleTerminate`

### Controllers and routing

- `#[Route]` on a method marks the method as used. This applies to `Symfony\Component\Routing\Attribute\Route`, to the legacy `Symfony\Component\Routing\Annotation\Route` and to attributes that extend them.
- `#[AsController]` on a class marks its constructor as used.

### Request payload DTOs

The provider reads `#[MapRequestPayload]` and `#[MapQueryString]` on method parameters. Attributes that extend them also apply.
The DTO class comes from the parameter type and from the `type` argument, for example `#[MapRequestPayload(type: ItemDto::class)] array $items`.

On the DTO class, the provider marks:

- The constructor as used.
- Public properties that are not static and not readonly as written.
- Public `set*` methods that accept one argument as used.
- Public `add*` and `remove*` methods that accept one argument as used, only when both methods of the pair exist.

Inherited properties and methods are included.

```php
final class CreateUserDto
{
    public string $name; // written

    public function setEmail(string $email): void {} // used
}

final class UserController
{
    #[Route('/users', methods: ['POST'])]
    public function create(#[MapRequestPayload] CreateUserDto $dto): Response {}
}
```

- The provider applies the same rules to nested DTOs. It finds them in the types of constructor parameters, public properties and mutator parameters. PHPDoc types also count, for example `list<ItemDto>`.
- For each constructor parameter and each `set*` method, the provider also reads the type of the property with the same name and the return type of its `get*`, `is*`, `has*` or `can*` method.
- The provider does not mark the properties as read. Your code must read them.

### Console

- `#[AsCommand]` on a class marks its constructor as used.
- `#[AsCommand]` on a method marks the method as used.
- The constructor of a non-abstract class that has a public method with `#[AsCommand]` is used. An inherited method also counts.
- `#[Interact]` on a method marks the method as used, when the class is a command class. A command class has `#[AsCommand]`, extends `Symfony\Component\Console\Command\Command`, or is a class from the previous rule. An inherited method also counts.

The provider reads the parameters of the command code. The command code is a method with `#[AsCommand]`, or the `__invoke` method of a class that has `#[AsCommand]` or extends `Command`.

- A parameter with `#[Argument]` or `#[Option]` and a backed enum type marks all cases of the enum as used.
- A parameter with `#[MapInput]` and a class type marks members of that input class:
    - Properties with `#[Argument]`, `#[Option]` or `#[MapInput]` are read and written.
    - Methods with `#[Interact]` are used.
    - The same rules apply to the class of a nested `#[MapInput]` property and to inherited members.

```php
#[AsCommand('app:import')]
final class ImportCommand
{
    public function __invoke(
        #[Argument] ImportMode $mode, // all cases of ImportMode are used
        #[MapInput] ImportInput $input, // #[Argument] and #[Option] properties of ImportInput are read and written
    ): int {}

    #[Interact]
    public function askForFile(): void {} // used
}
```

### Messenger

- `#[AsMessageHandler]` on a class marks the `__invoke` method as used. With the `method` argument, it marks that method instead.
- `#[AsMessageHandler]` on a method marks that method as used.

### Scheduler

- `#[AsSchedule]`, `#[AsCronTask]` and `#[AsPeriodicTask]` on a class mark its constructor as used.
- `#[AsCronTask]` and `#[AsPeriodicTask]` on a method mark the method as used.
- `#[AsCronTask]` and `#[AsPeriodicTask]` on a class mark the method from the `method` argument as used. Without the argument, they mark `__invoke`.

### Validator

- `#[Assert\Callback]` on a method marks the method as used.
- `#[Assert\Callback('validate')]` on a class marks the `validate` method of that class as used. The provider ignores a closure callback.
- `#[UniqueEntity(repositoryMethod: 'findByName')]` marks the method of the repository as used. The repository class comes from `#[Entity(repositoryClass: ...)]` on the same class.

### Forms

The provider finds the data class of a form in these calls:

- `OptionsResolver::setDefaults(['data_class' => Product::class])` and `OptionsResolver::setDefault('data_class', Product::class)`
- `createForm()` and `createFormBuilder()` of `AbstractController`
- `create()`, `createNamed()`, `createBuilder()` and `createNamedBuilder()` of `FormFactoryInterface`

For the controller and factory calls, it uses the `data_class` option. Without the option, it uses the type of the data argument, when that type is exactly one class.
The provider reads both arguments by their position.

On the data class, the provider marks:

- The constructor as used.
- Public non-static methods with the `get`, `set`, `is`, `has`, `can`, `add` or `remove` prefix and an uppercase letter after it, for example `getName`, as used.
- Public non-static properties as read and written.

```php
final class ProductType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Product::class]); // Product::getName, Product::setName, ... are used
    }
}
```

### YAML config

The provider scans the `.yaml` and `.yml` files in [`configDir`](#configdir).

```yaml
services:
    App\Sftp:
        arguments:
            $retries: !php/const App\Sftp::RETRY_LIMIT # the constant is used
            $mode: !php/enum App\SftpMode::PASSIVE # the enum case is used
```

### Symfony UX

Twig components are classes with `#[AsTwigComponent]` or `#[AsLiveComponent]`. On them, the provider marks:

- The constructor and the `mount` method as used.
- All public non-static methods as used and all public non-static properties as read, because the template can access them. The provider follows their types to other classes in the same way as for [Twig view data](twig.md).
- Methods with `#[PreMount]` or `#[PostMount]` as used.
- Methods with `#[ExposeInTemplate]` as used. A property with `#[ExposeInTemplate]` is read, and the method from its `getter` argument is used.
- The method from `template: new FromMethod('getTemplate')` as used.

Live components have more rules:

- A property with `#[LiveProp]` is read and written.
- The methods from the `hydrateWith`, `dehydrateWith`, `onUpdated` and `modifier` arguments of `#[LiveProp]` are used. The method from `fieldName` is used when the value ends with `()`.
- Methods with `#[LiveAction]` or with an attribute that extends it, for example `#[LiveListener]`, are used.
- Methods with `#[PostHydrate]`, `#[PreDehydrate]` or `#[PreReRender]` are used.
- The method from `#[AsLiveComponent(defaultAction: 'render')]` is used.

```php
#[AsLiveComponent]
final class Counter
{
    #[LiveProp(onUpdated: 'onCountUpdated')]
    public int $count = 0; // read and written

    public function onCountUpdated(): void {} // used

    #[LiveAction]
    public function increment(): void {} // used
}
```

## Notes

- Without a container XML, the provider marks a constructor as used only for `Bundle` classes, `#[AsEventListener]`, `#[AsCommand]`, `#[AsController]`, the scheduler attributes on a class and Twig components. Other services need a container XML, for example message handlers, event subscribers and `#[Route]` controllers without `#[AsController]`. See [Constructors](../README.md#constructors).
- For an attribute on a class, the provider marks the constructor only when the class declares it. It does not mark a constructor that the class inherits. The same applies to the method from the `method` argument of `#[AsCronTask]` and `#[AsPeriodicTask]`, and to the callback of `#[Assert\Callback]` on a class.
- For the properties of a `#[MapInput]` class, the provider does not mark enum cases. It marks them only for the parameters of the command code.
- Methods that override a method of Symfony, for example `Command::execute()` or `AbstractType::buildForm()`, are not part of this provider. The [vendor provider](../README.md#vendor) marks them as used.
- Magic methods like `__invoke` are never reported as dead. See [Limitations](../README.md#limitations).
- The listener names like `onKernelRequest` are a heuristic. The provider does not check that the class is a registered listener.
- For `#[AsEventListener]` on a class, the provider does not read the `method` argument.
- The provider reads these arguments only as named arguments: `repositoryMethod` of `#[UniqueEntity]`, `repositoryClass` of `#[Entity]`, `constructor` and `calls` of `#[Autoconfigure]`, `method` of `#[AsCronTask]` and `#[AsPeriodicTask]`, `defaultAction` of `#[AsLiveComponent]` and all arguments of `#[LiveProp]`.
- Method names from `getSubscribedEvents()`, tags and attribute arguments must be constant strings that PHPStan can resolve.
- The usages from `#[AutowireIterator]`, `#[TaggedIterator]`, `#[TaggedLocator]`, `#[AutowireLocator]` and `#[AutowireCallable]` belong to the method that has the parameter. If that method is dead, they do not keep other methods alive.
- The YAML scan matches only a namespaced class name without a leading backslash.
- Twig templates, `#[AsTwigFilter]` and similar attributes belong to the [Twig provider](twig.md).
- `#[AsDoctrineListener]`, `#[AutoconfigureTag('doctrine.event_listener')]` and other Doctrine rules belong to the [Doctrine provider](doctrine.md).
