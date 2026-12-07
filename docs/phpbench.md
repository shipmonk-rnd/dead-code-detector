# PhpBench

The provider marks the methods that PhpBench calls on your benchmark classes as used.

- **Provider:** [`PhpBenchUsageProvider`](../src/Provider/PhpBenchUsageProvider.php)
- **Enabled:** automatically, when `phpbench/phpbench` is installed
- **Config key:** `shipmonkDeadCode.usageProviders.phpbench`

## Configuration

```neon
parameters:
    shipmonkDeadCode:
        usageProviders:
            phpbench:
                enabled: null # null = autodetect, true / false = force
```

## Detected usages

The provider looks only at classes with a name that ends with `Bench`.
It looks only at public methods.

### Benchmark methods

- Methods with a name that starts with `bench`.

### Before and after methods

- Methods that a `#[BeforeMethods]` or `#[AfterMethods]` attribute names. The attribute can be on the class or on a method.
- Methods that a `@BeforeMethods` or `@AfterMethods` annotation of the class names.

### Param providers

- Methods that a `#[ParamProviders]` attribute or a `@ParamProviders` annotation of a method names.

```php
#[BeforeMethods('setUp')]
final class HashBench
{
    public function setUp(): void {} // used

    #[ParamProviders(['provideAlgorithms'])]
    #[AfterMethods('cleanup')]
    public function benchHash(array $params): void {} // used

    public function provideAlgorithms(): iterable {} // used

    public function cleanup(): void {} // used
}
```

## Notes

- The attributes and the annotations accept one method name or a list of method names.
- The `@BeforeMethods` and `@AfterMethods` annotations are detected only on the class, not on a method. Use the attributes for the method level.
