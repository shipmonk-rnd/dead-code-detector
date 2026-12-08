# Latte

The provider marks the members of the objects that your code passes to Latte templates as used.

- **Provider:** [`LatteUsageProvider`](../src/Provider/LatteUsageProvider.php)
- **Enabled:** automatically, when `latte/latte` is installed
- **Config key:** `shipmonkDeadCode.usageProviders.latte`

## Configuration

```neon
parameters:
    shipmonkDeadCode:
        usageProviders:
            latte:
                enabled: null # null = autodetect, true / false = force
```

## Detected usages

The provider does not read `.latte` files.
It reads the PHP code that passes data to a template, and it assumes that the template uses all public members of that data.

### View objects

A view object is an object that a template can access.
The provider finds the classes of view objects in the PHPStan type of the passed value. PHPDoc types count too, for example `list<Product>` gives `Product`.

For the class of each view object, the provider marks:

- each public non-static method as used, except methods with a name that starts with `__`
- each public non-static property as read

Then the provider does the same for each class in the return types of these methods and in the types of these properties.
It continues until it finds no new class.

```php
final class Product
{
    public string $name; // read

    public function getCategory(): Category {} // used, Category is also a view object

    private function loadPrice(): void {} // not marked
}
```

The provider limits the search to your code:

- It skips a class that is declared outside the paths that PHPStan analyses, for example a vendor class or a PHP built-in class. It does not continue from such a class.
- It includes inherited members, but it skips a member that is declared outside the analysed paths.

The provider uses the declared type of the data, not the runtime class.
When the type is an interface or a parent class, the provider marks only the members of that type.
It does not mark the methods that only an implementation or a child class declares, and it does not mark their overrides. The detector can report them as dead.

The [Twig](twig.md) and [Blade](blade.md) providers use the same rules for view objects.

### Parameters of `Latte\Engine`

The provider reads the second argument of `Latte\Engine::render()`, `renderToString()` and `createTemplate()`.

- **Array:** all classes in the type of the array are view objects.
- **Object:** Latte gives only the public properties of a parameters object to the template. The provider marks each public non-static property of the object as read, inherited properties included. The classes in the types of these properties are view objects. The provider does not mark the methods of the parameters object, except [`#[TemplateFilter]` and `#[TemplateFunction]`](#templatefilter-and-templatefunction) methods.

The provider uses the object rule only when the type of the argument is certainly an object. In all other cases, it uses the array rule.

```php
$latte->render('product.latte', ['product' => $product]); // Product is a view object

final class ProductParameters
{
    public string $title; // read

    public Product $product; // read, Product is a view object

    public function getTitle(): string {} // not marked
}

$latte->render('product.latte', new ProductParameters());
```

### Nette templates

The provider reads these calls on an object of type `Nette\Bridges\ApplicationLatte\Template`, for example `DefaultTemplate`:

| Call | Argument with the data |
|---|---|
| `render($file, $params)` | second |
| `renderToString($file, $params)` | second |
| `add($name, $value)` | second |
| `setParameters($params)` | first |

The provider also reads assignments to a property of a template.
Here the type of the object can be `Nette\Bridges\ApplicationLatte\Template` or the `Nette\Application\UI\Template` interface.

```php
$this->template->product = $product;
$this->template->items[] = $item;
$this->template->menu['main'][] = $item;
$this->template->cart ??= $cart;
$this->template->add('order', $order);
$this->template->setParameters(['user' => $user]);
```

In all these cases, all classes in the type of the value are view objects.

### Typed templates

A typed template is a class that extends `Nette\Bridges\ApplicationLatte\Template`. The provider does this for each typed template:

- It marks each public non-static property that the class declares as read.
- It does not continue to the types of these properties. A value gets into the property by an assignment, and the provider reads the assignments.
- It marks the properties `$user`, `$baseUrl`, `$basePath`, `$flashes`, `$control` and `$presenter` as written, because the Nette `TemplateFactory` fills them. The class must declare the property as public and non-static.
- It does not mark the methods of the typed template.

```php
final class ProductTemplate extends Template
{
    public Product $product; // read; Product becomes a view object when your code assigns it

    public Presenter $presenter; // read and written

    public string $basePath; // read and written
}
```

### `#[TemplateFilter]` and `#[TemplateFunction]`

The provider marks each public method with the `Latte\Attributes\TemplateFilter` or `Latte\Attributes\TemplateFunction` attribute as used.
It does this in each class. It does not check that your code passes the class to a template.

## Notes

- The provider cannot tell which members a template really uses. All public members of a view object are used.
- The provider needs a type. A value of type `mixed` gives no class, so nothing is marked.
- The provider reads the arguments by position. It does not resolve named arguments.
- The calls in the [Nette templates](#nette-templates) table are not detected on the `Nette\Application\UI\Template` interface. Only the assignments are.
- Only the assignments `=` and `??=` are detected.
- For a typed template, only an assignment (`=` or `??=`) counts as a write. A property that gets its value only from `render($file, $params)` or `setParameters()` is still reported as never written. The six properties that Nette fills are the exception.
- The provider does not read presenter properties with `#[TemplateVariable]`. Their classes are not view objects.
- In the [debug output](../README.md#debugging), the note of each usage shows the call and the path to the class of the member. For example, the members of `Category` have the note `App\ProductPresenter::renderDetail(42) -> Product::getCategory`.
