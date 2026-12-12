# Twig

The provider marks the members that a Twig template can use as used: the members of view objects and the methods of filters, functions and tests.

- **Provider:** [`TwigUsageProvider`](../src/Provider/TwigUsageProvider.php)
- **Enabled:** automatically, when `twig/twig`, `symfony/framework-bundle` or `symfony/twig-bridge` is installed
- **Config key:** `shipmonkDeadCode.usageProviders.twig`

## Configuration

```neon
parameters:
    shipmonkDeadCode:
        usageProviders:
            twig:
                enabled: null # null = autodetect, true / false = force
```

## Detected usages

### Data passed to a template

The provider does not read the template files.
It finds the PHP code that passes data to a template and reads the type of that data.

The provider reads the parameters argument of these method calls:

| Called on | Methods |
|---|---|
| `Twig\Environment` | `render`, `display` |
| `Twig\TemplateWrapper` | `render`, `display`, `stream`, `renderBlock`, `displayBlock`, `streamBlock` |
| `Symfony\Bundle\FrameworkBundle\Controller\AbstractController` | `render`, `renderView`, `renderBlock`, `renderBlockView`, `stream` |

Child classes of these classes are included.

The provider also reads each `return` of a method that has the `#[Template]` attribute.
It knows `Symfony\Bridge\Twig\Attribute\Template` and the legacy `Sensio\Bundle\FrameworkExtraBundle\Configuration\Template`.

```php
final class ProductController extends AbstractController
{
    public function detail(Product $product): Response
    {
        return $this->render('product/detail.html.twig', [
            'product' => new ProductView($product), // ProductView is a view object
        ]);
    }

    #[Template('product/list.html.twig')]
    public function list(): array
    {
        return ['products' => $this->loadProductViews()]; // list<ProductView>
    }
}
```

The provider takes the PHPStan type of the data and collects each class in that type.
This includes classes in array values, in generic types and in union types.
Each collected class is a view object.

### Members of a view object

The provider cannot know which members the template uses.
Thus, it marks all members that a template can reach:

- Each public non-static method is marked as used. Methods with a name that starts with `__` are skipped. The constructor is one of them.
- Each public non-static property is marked as read.
- Inherited members are included.

The provider uses the declared type of the data, not the runtime class.
When the type is an interface or a parent class, the provider marks only the members of that type.
It does not mark the methods that only an implementation or a child class declares, and it does not mark their overrides. The detector can report them as dead.

Then the provider continues transitively.
It collects the classes in the return type of each marked method and in the type of each marked property.
Types from PHPDoc are included. Each of these classes is a view object too.

```php
final class ProductView
{
    public string $name; // read

    public function getPrice(): Money {} // used, continues with Money

    /** @return list<VariantView> */
    public function getVariants(): array {} // used, continues with VariantView

    public static function fromEntity(Product $product): self {} // static, not marked
    private function format(): string {} // not public, not marked
}
```

The depth has no limit. The traversal stops at:

- A class that is not in the analysed paths of PHPStan (`paths`), for example a class from `vendor`. The provider marks no member of it and does not continue from it.
- A member that a class outside the analysed paths declares, for example a method of a vendor parent class.
- A class that the same call already visited. This prevents endless loops in circular references.
- A class that PHPStan does not know.

### Filters, functions and tests via attributes

A method with `#[AsTwigFilter]`, `#[AsTwigFunction]` or `#[AsTwigTest]` (namespace `Twig\Attribute`) is marked as used.

```php
final class TextExtension
{
    #[AsTwigFilter('rot13')]
    public function rot13(string $text): string {} // used
}
```

### Filters, functions and tests via callables

The provider reads the callable argument of `new TwigFilter(...)`, `new TwigFunction(...)` and `new TwigTest(...)`.
It marks the method as used for these forms of the callable:

- An array of a class name and a method name: `[TextRuntime::class, 'rot13']`.
- A string: `'App\Twig\TextRuntime::rot13'`.

```php
new TwigFilter('rot13', [TextRuntime::class, 'rot13']); // TextRuntime::rot13 is used
new TwigFunction('lipsum', TextRuntime::class . '::lipsum'); // TextRuntime::lipsum is used
```

- The class name and the method name must be constant strings. If more values are possible, the provider marks all combinations.
- The callable can be a named argument.
- The usage belongs to the place of the `new` expression. If the method with the `new` expression is dead, the callable is transitively dead.

## Notes

- The provider marks all public members of a view object, also those that no template uses. Thus, an unused public member of a view object is not reported.
- The usages of view object members are entry points. They stay, also when the method with the `render` call is dead.
- The provider takes the parameters argument by its position in the `render` call. It does not reorder named arguments.
- The provider does not detect data that reaches a template in another way, for example `Environment::addGlobal()`.
- The detector finds first-class callables (`$this->rot13(...)`) and callable arrays with an object (`[$this, 'rot13']`) without this provider.
- The usage note holds the path from the `render` call to the class of the member. For example, the members of `Money` have the note `App\Controller\ProductController::detail(12) -> ProductView::getPrice`. The [debug output](../README.md#debugging) shows it.
- The [Symfony provider](symfony.md) uses the same traversal for the public members of Symfony UX `#[AsTwigComponent]` classes.
