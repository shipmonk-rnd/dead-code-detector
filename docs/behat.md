# Behat

The provider marks the methods that Behat calls on your context classes as used.

- **Provider:** [`BehatUsageProvider`](../src/Provider/BehatUsageProvider.php)
- **Enabled:** automatically, when `behat/behat` is installed
- **Config key:** `shipmonkDeadCode.usageProviders.behat`

## Configuration

```neon
parameters:
    shipmonkDeadCode:
        usageProviders:
            behat:
                enabled: null # null = autodetect, true / false = force
```

## Detected usages

The provider looks only at classes that implement `Behat\Behat\Context\Context`.

### Context constructors

- The constructor of each context class. Behat creates the contexts.

### Step definitions, hooks and transformations

Methods with one of these annotations or attributes:

| Kind | Annotation | Attribute |
|---|---|---|
| Step definition | `@Given`, `@When`, `@Then` | `#[Given]`, `#[When]`, `#[Then]` |
| Scenario hook | `@BeforeScenario`, `@AfterScenario` | `#[BeforeScenario]`, `#[AfterScenario]` |
| Step hook | `@BeforeStep`, `@AfterStep` | `#[BeforeStep]`, `#[AfterStep]` |
| Feature hook | `@BeforeFeature`, `@AfterFeature` | `#[BeforeFeature]`, `#[AfterFeature]` |
| Suite hook | `@BeforeSuite`, `@AfterSuite` | `#[BeforeSuite]`, `#[AfterSuite]` |
| Transformation | `@Transform` | `#[Transform]` |

The attributes are from the `Behat\Step`, `Behat\Hook` and `Behat\Transformation` namespaces.

```php
final class CartContext implements Context
{
    public function __construct(private Cart $cart) {} // used

    #[Given('I have a product')]
    public function iHaveAProduct(): void {} // used

    /**
     * @Then I should see :count items in my cart
     */
    public function iShouldSeeItems(int $count): void {} // used

    /**
     * @Transform :count
     */
    public function toInt(string $count): int {} // used
}
```

## Notes

- A method without one of these annotations or attributes is not marked. It must have a usage in your code.
- The provider matches the annotation names with the exact letter case, for example `@Given`. Behat also accepts `@given`. The provider does not detect it.
- The provider also checks the methods that a context class inherits. It does not check the visibility, but Behat calls only public methods.
