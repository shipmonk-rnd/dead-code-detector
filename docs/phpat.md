# PHPat

The provider marks the architecture test methods that [PHPat](https://github.com/carlosas/phpat) calls as used.

- **Provider:** [`PhpatUsageProvider`](../src/Provider/PhpatUsageProvider.php)
- **Enabled:** automatically, when `phpat/phpat` is installed
- **Config key:** `shipmonkDeadCode.usageProviders.phpat`

## Configuration

```neon
parameters:
    shipmonkDeadCode:
        usageProviders:
            phpat:
                enabled: null # null = autodetect, true / false = force
```

## Detected usages

### Architecture test methods

The provider looks only at classes that are registered in the PHPStan DI container with the `phpat.test` tag.
In these classes, it marks these public methods as used:

- Methods with a name that starts with `test`.
- Methods with the `#[TestRule]` attribute.

```neon
# phpstan.neon
services:
    -
        class: App\Tests\Architecture\LayerTest
        tags:
            - phpat.test
```

```php
final class LayerTest
{
    public function testDomainDoesNotDependOnInfrastructure(): Rule {} // used

    #[TestRule]
    public function controllersAreFinal(): Rule {} // used

    public function helper(): void {} // not marked
}
```

## Notes

- A class without the `phpat.test` tag is not a test for PHPat. The provider does not mark its `test*` methods.
- The provider marks only the methods that the tagged class declares. PHPat also calls the public test methods that the class inherits. The provider does not mark them, unless the parent class has the tag too.
- The [PHPStan provider](phpstan.md) marks the constructors of the test classes as used, because the classes are services.
