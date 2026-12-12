# Nette

The provider marks the methods that Nette calls by name convention as used.
It also marks the constructors and static methods that the Nette DI container calls as used.

- **Provider:** [`NetteUsageProvider`](../src/Provider/NetteUsageProvider.php)
- **Enabled:** automatically, when `nette/application`, `nette/component-model` or `nette/utils` is installed
- **Config key:** `shipmonkDeadCode.usageProviders.nette`

## Configuration

```neon
parameters:
    shipmonkDeadCode:
        usageProviders:
            nette:
                enabled: null # null = autodetect, true / false = force
                containerNeonPaths: # default is an empty list
                    - %currentWorkingDirectory%/config/services.neon
                    - %currentWorkingDirectory%/config/extensions.neon
```

`containerNeonPaths` is a list of the NEON files that configure your DI container.
The provider reads these files to find the classes and static methods that the container uses, see [DI container](#di-container).

- PHPStan does not expand a relative path in this list. The provider reads it relative to the current working directory. Use an absolute path or `%currentWorkingDirectory%`.
- The option needs the `nette/neon` package. The analysis fails with an exception when the package is not installed.
- The analysis fails with an exception when the provider cannot read a file.
- The provider does not follow the `includes` section of a file. Add each file to the list.

## Detected usages

### Presenters and components

The provider marks a method as used when its name starts with one of these prefixes and its class has the given type:

| Method name | Type of the class |
|---|---|
| `handle*` | implements `Nette\Application\UI\SignalReceiver` (for example `Component`, `Control`, `Presenter`) |
| `createComponent*` | extends `Nette\ComponentModel\Container` |
| `render*` | extends `Nette\Application\UI\Control` |
| `action*` | extends `Nette\Application\UI\Presenter` |
| `inject*` | extends `Nette\Application\UI\Presenter` |

- The comparison of the prefix ignores the letter case, except for `inject`.
- The name can be equal to the prefix. Thus `render()` of a control is also used.
- The provider does not check the visibility of the method.

```php
final class ProductPresenter extends Presenter
{
    public function injectCart(Cart $cart): void {} // used

    public function actionDetail(int $id): void {} // used

    public function renderDetail(int $id): void {} // used

    public function handleAddToCart(int $id): void {} // used

    protected function createComponentOrderForm(): Form {} // used
}
```

### `SmartObject` magic properties

The rule applies to a class that uses the `Nette\SmartObject` trait. The trait can also come from a parent class.

The provider reads the `@property`, `@property-read`, `@property-write` and `@property-deprecated` annotations of the class.
A magic property `$name` is valid when the class has an accessor method that is not private and not static:

- `getName()` or `isName()`, for all annotations except `@property-write`
- `setName()`, for all annotations except `@property-read`

The provider marks the `getName()`, `isName()` and `setName()` methods of a valid magic property as used.
The accessor names are case-sensitive.

```php
/**
 * @property float $radius
 * @property-read bool $visible
 */
class Circle
{
    use SmartObject;

    protected function getRadius(): float {} // used

    protected function setRadius(float $radius): void {} // used

    protected function isVisible(): bool {} // used
}
```

The annotation can be on the class that declares the method, on one of its parents or on one of its traits.
The provider looks for the accessor on the class that has the annotation. Thus, an annotation on a parent class does not count when only a child class declares the accessor.

### DI container

The provider detects these usages only when you set `containerNeonPaths`.

#### Services

For each item of the `services` section, the provider marks the constructor of the service class as used.
It finds the class in these forms:

```neon
services:
    - App\Mailer                       # App\Mailer::__construct is used
    cache: App\Cache
    logger: App\Logger(%logFile%)
    router:
        create: App\Router             # also the legacy key `factory`
    clock:
        type: App\Clock                # also the key `class`
    orderFormFactory:
        implement: App\OrderFormFactory
```

- The provider reads the keys in this order: `create`, `factory`, `class`, `type`, `implement`. It uses the first key that exists.
- When the class inherits its constructor, the provider marks the constructor of the parent that declares it.
- When the class is an interface with a `create()` method, Nette generates the factory. The provider marks the constructor of each class in the return type of `create()` as used.
- The provider ignores a service with `imported: true`, and also the statements in its arguments.
- The provider ignores references to other services, for example `@other` and `@other::make()`.
- The provider ignores names that are not classes known to PHPStan.

#### Statements

A statement is a NEON entity with parentheses. The provider finds statements in all sections of the file, except `parameters` and `includes`.
Thus it also finds them in service arguments, in `setup` items and in the configs of extensions.

- `App\Foo(...)` marks the constructor of `App\Foo` as used.
- `App\Foo::create(...)` marks the static method `App\Foo::create` as used.

A service creator and a `setup` item can also be a callable without parentheses:

- `App\Foo::create` as a service creator, or as a `setup` item of a service or of a `decorator` item
- `[App\Foo, create]` as a service creator

```neon
services:
    - App\Registry::create()                # App\Registry::create is used
    - App\Registry::create                  # the same, without parentheses
    - [App\Registry, create]                # the same, as an array callable
    mailer:
        create: App\Mailer(App\Transport()) # both constructors are used
        setup:
            - App\Hooks::register           # App\Hooks::register is used

decorator:
    App\Model\Repository:
        setup:
            - App\Hooks::boot               # App\Hooks::boot is used

sentry:
    integrations:
        - App\Sentry\Integration(null)      # App\Sentry\Integration::__construct is used
```

The provider marks a method from these forms only when the method exists and is static.

## Notes

- The provider marks only methods. It does not mark properties, for example properties with `#[Inject]`, `#[Persistent]` or `#[TemplateVariable]`.
- The provider marks `inject*` methods only in presenters, not in other services.
- `startup`, `beforeRender`, `afterRender` and `shutdown` override methods of `Presenter`. The [vendor provider](../README.md#vendor) marks them as used.
- For `SmartObject`, the provider does not check that your code reads or writes the magic property.
- For `SmartObject`, the provider does not use the annotation variant when it marks the methods. For example, a `setName()` method of a valid `@property-read` property is also marked.
- The provider does not know services that the NEON files do not name. Examples are presenters that Nette finds automatically, services from the `search` section and services that an extension registers in PHP code. If their constructors are reported, see [Constructors](../README.md#constructors).
- The provider skips the `parameters` section, because the container evaluates a statement there only when the parameter is used.
- Outside of the `services` section, the provider detects only statements with parentheses. It does not detect a class name without parentheses, for example `foo: App\FooExtension` in the `extensions` section. It also does not detect a callable string without parentheses, for example `callback: App\Foo::create` in the config of an extension.
