# PHPUnit

The provider marks the methods that PHPUnit calls on your test classes as used.

- **Provider:** [`PhpUnitUsageProvider`](../src/Provider/PhpUnitUsageProvider.php)
- **Enabled:** automatically, when `phpunit/phpunit` is installed
- **Config key:** `shipmonkDeadCode.usageProviders.phpunit`

## Configuration

```neon
parameters:
    shipmonkDeadCode:
        usageProviders:
            phpunit:
                enabled: null # null = autodetect, true / false = force
```

## Detected usages

The provider looks only at classes that extend `PHPUnit\Framework\TestCase`.
It skips private test methods and private fixture methods.
A method from a trait is detected in the class that uses the trait.

### Test methods

- Methods with a name that starts with `test`.
- Methods with the `@test` annotation or the `#[Test]` attribute.

```php
final class UserTest extends TestCase
{
    public function testName(): void {} // used

    #[Test]
    public function emailIsValidated(): void {} // used
}
```

### Fixture methods

Methods with one of these annotations or attributes:

| Annotation | Attribute |
|---|---|
| `@before` | `#[Before]` |
| `@after` | `#[After]` |
| `@beforeClass` | `#[BeforeClass]` |
| `@afterClass` | `#[AfterClass]` |
| `@preCondition` | `#[PreCondition]` |
| `@postCondition` | `#[PostCondition]` |

### Data providers

The provider reads the data providers of each test method:

- `@dataProvider provideNames` and `#[DataProvider('provideNames')]` mark the method of the test class as used.
- `@dataProvider \App\Providers::provideNames` and `#[DataProviderExternal(Providers::class, 'provideNames')]` mark the method of the other class as used.

```php
final class UserTest extends TestCase
{
    #[DataProvider('provideNames')]
    public function testName(string $name): void {}

    public static function provideNames(): iterable {} // used

    #[DataProviderExternal(UserProviders::class, 'provideEmails')] // UserProviders::provideEmails is used
    public function testEmail(string $email): void {}
}
```

PHPUnit resolves a data provider without a class name on the concrete test class.
Thus, the provider also marks an override of such a data provider in a child of the test class as used.

## Notes

- `setUp`, `tearDown`, `setUpBeforeClass` and similar methods override methods of `TestCase`. The [vendor provider](../README.md#vendor) marks them as used.
- The provider reads data providers only from test methods.
- Write the `@dataProvider` value without parentheses. The provider does not detect `@dataProvider provideNames()`.
- The provider finds annotations with a substring search in the doc comment. Thus, `@testdox` and `@testWith` also make a method a test method.
