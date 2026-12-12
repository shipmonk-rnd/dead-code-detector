# PHPStan

The provider marks the constructors of your PHPStan services (rules, extensions, ...) as used.

- **Provider:** [`PhpStanUsageProvider`](../src/Provider/PhpStanUsageProvider.php)
- **Enabled:** by default, without autodetection
- **Config key:** `shipmonkDeadCode.usageProviders.phpstan`

## Configuration

```neon
parameters:
    shipmonkDeadCode:
        usageProviders:
            phpstan:
                enabled: true # true / false
```

## Detected usages

### Constructors of services

The provider asks the PHPStan DI container of the current analysis for each analysed class.
If the container has a service of that class or of a child class, the provider marks the constructor as used.

```neon
# extension.neon
services:
    -
        class: App\PHPStan\NoEvalRule
        tags:
            - phpstan.rules.rule
```

```php
final class NoEvalRule implements Rule
{
    public function __construct(private ReflectionProvider $reflectionProvider) {} // used

    public function getNodeType(): string {} // used, see Notes

    public function processNode(Node $node, Scope $scope): array {} // used, see Notes
}
```

## Notes

- The container must know your services. Include the config file that registers them (for example your `extension.neon` or `rules.neon`) in the `phpstan.neon` that you use for the analysis.
- The provider marks only constructors. Methods such as `Rule::processNode` override methods from PHPStan. The [vendor provider](../README.md#vendor) marks them as used.
