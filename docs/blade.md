# Blade

The provider marks the members of the objects that your code passes to Blade views as used. It also marks view composers and view creators.

- **Provider:** [`BladeUsageProvider`](../src/Provider/BladeUsageProvider.php)
- **Enabled:** automatically, when `laravel/framework` is installed
- **Config key:** `shipmonkDeadCode.usageProviders.blade`

## Configuration

```neon
parameters:
    shipmonkDeadCode:
        usageProviders:
            blade:
                enabled: null # null = autodetect, true / false = force
                deduplicateAcrossViews: true
```

### `deduplicateAcrossViews`

A large project passes the same classes to many views.
Without deduplication, the provider creates the usages of the full object tree again for each call.
This can use too much memory, see [#349](https://github.com/shipmonk-rnd/dead-code-detector/issues/349).

- `true` (default): each PHPStan process marks the members of a class only one time, at the first call that reaches the class. Later calls that reach the same class add no usages.
- `false`: the provider marks the members at each call.

One usage is sufficient to keep a member.
Thus, a full analysis without a usage excluder gives the same dead members with both values.

With `true`, there are two differences:

- The [debug output](../README.md#debugging) can show fewer calls than exist for a member of a view object. It starts with a warning about it.
- A [usage excluder](../README.md#excluding-usages-in-tests) can exclude the only usage. For example, the tests excluder excludes the first call when it is in a test. The later calls in your production code add no usages, so the members are reported as dead.

Set the option to `false` when you use a usage excluder or when you need to see all calls. Expect a higher memory usage.

The option has an effect only on Blade. The Twig and Latte providers do not deduplicate.

## Detected usages

### View data

The provider does not read the Blade templates, so it does not know which members a template uses.
Instead, it finds the PHP calls that pass data to a view.
Then it marks all public members of the passed objects as used.

The provider recognizes these calls:

| Call | Receiver | Data argument |
|---|---|---|
| `view('name', $data)` | Function `view` | Second |
| `View::make('name', $data)`, `View::first([...], $data)` | Static call on `Illuminate\Support\Facades\View` | Second |
| `$factory->make('name', $data)`, `$factory->first([...], $data)` | Object of type `Illuminate\Contracts\View\Factory` | Second |
| `$responseFactory->view('name', $data)` | Object of type `Illuminate\Contracts\Routing\ResponseFactory` | Second |
| `$view->with('key', $value)` | Object of type `Illuminate\Contracts\View\View` | Second |
| `$view->with(['key' => $value])` | Object of type `Illuminate\Contracts\View\View` | First |

A call without the data argument adds no usages.

The provider reads the PHPStan type of the data argument and collects every class that the type references.
Thus, the argument can be an array literal or a variable, and the array keys do not matter.

### Members of a view object

For each collected class, the provider marks:

- all public, non-static methods as used, except methods with a name that starts with `__` (this includes the constructor),
- all public, non-static properties as read.

Inherited members are included.

The provider uses the declared type of the data, not the runtime class.
When the type is an interface or a parent class, the provider marks only the members of that type.
It does not mark the methods that only an implementation or a child class declares, and it does not mark their overrides. The detector can report them as dead.

Then the provider follows the return type of each marked method and the type of each marked property.
It does the same steps for every class that these types reference.
The depth is not limited.
The types are PHPStan types, so a PHPDoc type such as `list<OrderItem>` leads to `OrderItem`.

The provider stops at a class in these cases:

- The file of the class is not in the analysed paths of PHPStan (`paths`). This applies to classes from `vendor`. The provider also skips members that a view object inherits from such a class.
- The provider already processed the class for the same call. This prevents an endless loop on circular references.
- The class does not exist.
- `deduplicateAcrossViews` is on and the provider already processed the class for another call.

```php
final class OrderViewModel
{
    public function __construct(
        public string $title, // read
    ) {}

    public function getCustomer(): CustomerViewModel {} // used, the provider continues with CustomerViewModel

    /** @return list<OrderItem> */
    public function getItems(): array {} // used, the provider continues with OrderItem

    public static function fromOrder(Order $order): self {} // not marked, it is static

    protected function format(): string {} // not marked, it is not public
}

class OrderController
{
    public function show(): View
    {
        return view('order.show', ['order' => new OrderViewModel('Order')]);
    }

    public function edit(): View
    {
        return view('order.edit')->with('order', new OrderViewModel('Edit'));
    }
}
```

### View composers and view creators

The provider reads the calls of `composer` and `creator` on the `View` facade and on objects of type `Illuminate\Contracts\View\Factory`.
The second argument must be a constant string, for example `Foo::class` or `'Foo@method'`.

- `composer` marks the constructor and the `compose` method of the class as used.
- `creator` marks the constructor and the `create` method of the class as used.
- With the `Class@method` syntax, the provider marks the constructor and the given method.

```php
View::composer('layouts.app', BreadcrumbsComposer::class); // BreadcrumbsComposer::__construct and ::compose are used
View::creator('partials.sidebar', SidebarCreator::class); // SidebarCreator::__construct and ::create are used
View::composer('layouts.admin', 'App\View\AdminComposer@customCompose'); // AdminComposer::__construct and ::customCompose are used
```

These usages start at the call.
Thus, when the method that contains the call is dead, the composer methods are transitively dead too.

## Notes

- The usages of view data do not depend on other code. A member of a view object stays used when the method that renders the view is dead.
- The provider marks every public member of a view object, also a member that no template uses. Thus, such a member is not reported as dead.
- The provider handles only the calls in the table above. It does not detect other ways to pass data to a view, for example `View::share()`, magic `withXxx()` calls such as `->withOrder($order)`, the third argument (`$mergeData`) of `view()`, `make()` and `first()`, mailables and Blade components.
- In the [debug output](../README.md#debugging), the note of a usage shows the path from the call to the class of the member. For example, the note for the members of `CustomerViewModel` is `App\OrderController::show(42) -> OrderViewModel::getCustomer`. The start of the path is `unknown` when the call is not in a class method.
- The [Twig](twig.md) and [Latte](latte.md) providers follow view objects in the same way.
- The [Laravel provider](laravel.md) and the [Eloquent provider](eloquent.md) cover the other parts of the framework.
