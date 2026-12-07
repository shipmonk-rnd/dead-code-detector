# Nette Tester

The provider marks the methods that Nette Tester calls on your test classes as used.

- **Provider:** [`NetteTesterUsageProvider`](../src/Provider/NetteTesterUsageProvider.php)
- **Enabled:** automatically, when `nette/tester` is installed
- **Config key:** `shipmonkDeadCode.usageProviders.netteTester`

## Configuration

```neon
parameters:
    shipmonkDeadCode:
        usageProviders:
            netteTester:
                enabled: null # null = autodetect, true / false = force
```

## Detected usages

The provider looks only at classes that extend `Tester\TestCase`.
It reads all methods of the class, inherited methods included.

### Test methods

- Public methods with a name that matches `^test[A-Z0-9_]`. This is `test` and then an uppercase letter, a digit or an underscore.

### Lifecycle methods

- The `setUp` and `tearDown` methods. The comparison of the name ignores the letter case.

### Data providers

- `@dataProvider provideUsers` in the doc comment of a method marks the `provideUsers` method of the test class as used.
- The provider ignores a value with a dot, because it is a file, for example `@dataProvider fixtures/users.ini`.
- The comparison of the annotation name ignores the letter case.

```php
final class UserTest extends TestCase
{
    protected function setUp(): void {} // used

    public function testName(): void {} // used

    /**
     * @dataProvider provideEmails
     */
    public function testEmail(string $email): void {} // used

    public function provideEmails(): array {} // used

    public function testing(): void {} // not marked, the name does not match the pattern
}
```

## Notes

- The provider reads `@dataProvider` from each method of the class, not only from test methods.
- The provider does not check the visibility of `setUp`, `tearDown` and the data provider methods.
