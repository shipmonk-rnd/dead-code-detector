# Laravel

The provider marks the methods and properties that Laravel calls or reads without a visible call in your code as used.

- **Provider:** [`LaravelUsageProvider`](../src/Provider/LaravelUsageProvider.php), [`LaravelTestLifecycleUsageProvider`](../src/Provider/LaravelTestLifecycleUsageProvider.php)
- **Enabled:** automatically, when `laravel/framework` is installed
- **Config key:** `shipmonkDeadCode.usageProviders.laravel`

Models, factories, seeders and migrations belong to the [Eloquent](eloquent.md) provider.
View data belongs to the [Blade](blade.md) provider.

## Configuration

```neon
parameters:
    shipmonkDeadCode:
        usageProviders:
            laravel:
                enabled: null # null = autodetect, true / false = force
```

The option controls both provider classes.

## Detected usages

The provider compares all method names case-insensitively.

### Routes

The provider reads route registrations from these calls:

- Static calls on `Illuminate\Support\Facades\Route` or `Illuminate\Routing\Router`.
- Method calls on an object that implements `Illuminate\Contracts\Routing\Registrar`, for example an `Illuminate\Routing\Router` instance.

| Route method | Action argument | Marked as used |
|---|---|---|
| `get`, `post`, `put`, `patch`, `delete`, `options`, `any` | second | the action method and `__construct` of the controller |
| `match` | third | the action method and `__construct` of the controller |
| `resource` | second (controller class) | `__construct`, `index`, `create`, `store`, `show`, `edit`, `update`, `destroy` |
| `apiResource` | second (controller class) | `__construct`, `index`, `store`, `show`, `update`, `destroy` |

The action of `get`, `post`, `put`, `patch`, `delete`, `options`, `any` and `match` can have these forms:

| Action | Action method |
|---|---|
| `[UserController::class, 'index']` | `index` |
| `'App\Http\Controllers\UserController@index'` | `index` |
| `['uses' => 'App\Http\Controllers\UserController@index']` | `index` |
| `UserController::class` | `__invoke` |
| `['uses' => UserController::class]` | `__invoke` |

A leading backslash in the class name is accepted.

```php
Route::get('/users', [UserController::class, 'index']); // UserController::index and UserController::__construct are used
Route::post('/users', 'App\Http\Controllers\UserController@store');
Route::match(['GET', 'POST'], '/health', HealthController::class); // HealthController::__invoke is used
Route::apiResource('comments', CommentController::class);

$router->put('/users/{id}', [UserController::class, 'update']); // $router is Illuminate\Routing\Router
```

### Events and listeners

**Calls.** These rules apply to static calls on `Illuminate\Support\Facades\Event` or `Illuminate\Events\Dispatcher`:

- `Event::listen($event, SendInvoice::class)` marks `SendInvoice::handle` and `SendInvoice::__construct` as used.
- `Event::subscribe(OrderSubscriber::class)` marks `OrderSubscriber::subscribe` and `OrderSubscriber::__construct` as used.

**`EventServiceProvider` properties.** The provider reads the default values of `$listen` and `$subscribe` in classes that extend `Illuminate\Foundation\Support\Providers\EventServiceProvider`.
It marks the listener method and `__construct` of each listed class as used.

```php
class EventServiceProvider extends \Illuminate\Foundation\Support\Providers\EventServiceProvider
{
    protected $listen = [
        OrderCreated::class => [
            SendInvoice::class,                  // SendInvoice::handle is used
            'App\Listeners\NotifyStock@onOrder', // NotifyStock::onOrder is used
            [UpdateStats::class, 'onOrder'],     // UpdateStats::onOrder is used
        ],
    ];

    protected $subscribe = [
        OrderSubscriber::class, // OrderSubscriber::subscribe is used
    ];
}
```

**Auto-discovered listeners.** In every class, the provider marks a method as used when all these conditions are true:

- The method is public.
- The method name starts with `handle`, or the method is `__invoke`.
- The first parameter has a class type, in the native signature or in PHPDoc. A nullable type and a union that contains a class also count.

The provider also marks `__construct` of a class that has such a method.

```php
final class SendShipmentNotification
{
    public function __construct(private Mailer $mailer) {} // used

    public function handle(OrderShipped $event): void {} // used

    public function handleOrderCancelled(OrderCancelled $event): void {} // used

    public function handleRetry(string $orderId): void {} // not marked, the first parameter is not a class
}
```

### Scheduler

`Schedule::job(CleanupJob::class)` marks `CleanupJob::handle` and `CleanupJob::__construct` as used.
The rule applies to static calls on `Illuminate\Support\Facades\Schedule` or `Illuminate\Console\Scheduling\Schedule`.

### Gates and policies

**Registration.** These rules apply to static calls on `Illuminate\Support\Facades\Gate` or `Illuminate\Auth\Access\Gate`:

- `Gate::define('manage-songs', [SongPolicy::class, 'manage'])` marks `SongPolicy::manage` and `SongPolicy::__construct` as used.
- `Gate::define('check-license', LicenseChecker::class)` marks `LicenseChecker::__invoke` and `LicenseChecker::__construct` as used.
- `Gate::policy(Album::class, AlbumPolicy::class)` marks all public methods that `AlbumPolicy` declares as used.

**Policy classes.** A class is a policy when its full name contains `\Policies\` and ends with `Policy`.
The provider marks these methods of a policy as used: `before`, `viewAny`, `view`, `create`, `update`, `delete`, `restore`, `forceDelete`.

**Ability checks.** The provider marks the policy method of a checked ability as used. It reads these calls:

| Call | Condition |
|---|---|
| `Gate::allows()`, `Gate::denies()`, `Gate::check()`, `Gate::any()`, `Gate::none()`, `Gate::authorize()` | static call on `Illuminate\Support\Facades\Gate` or `Illuminate\Auth\Access\Gate` |
| `$this->authorize()` | the class of the object uses the trait `Illuminate\Foundation\Auth\Access\AuthorizesRequests` |
| `$user->can()` | the class of the object implements `Illuminate\Contracts\Auth\Access\Authorizable` or uses the trait `Illuminate\Foundation\Auth\Access\Authorizable` |
| `$user->cannot()`, `$user->cant()` | the class of the object uses the trait `Illuminate\Foundation\Auth\Access\Authorizable` |

- The first argument is the ability. It must be a constant string. The provider converts kebab-case to camelCase.
- The second argument is the model. It can be an object or a class name.
- The provider builds the candidate policy names from the model class, like `Gate::guessPolicyName()`:
  - `<namespace>\Policies\<Model>Policy`, where `<namespace>` is the namespace of the model or one of its parent namespaces.
  - For a model in a sub-namespace of `Models`, also the names with `\Models\` replaced by `\Models\Policies\` and by `\Policies\`.
- The provider marks the method on every candidate class that exists.

```php
// $song is App\Models\Song
$this->authorize('force-download', $song); // App\Policies\SongPolicy::forceDownload is used
$user->can('publish', Post::class);        // App\Policies\PostPolicy::publish is used
Gate::allows('approve', $song);            // App\Policies\SongPolicy::approve is used
```

### Real-time facades

A static call on a class in the `Facades\` namespace marks the called method and `__construct` of the underlying class as used.
The provider also marks their overrides in the child classes of that class.

```php
\Facades\App\Services\Billing::charge($order); // App\Services\Billing::charge and ::__construct are used
```

The provider skips the methods of the `Facade` base class: `clearResolvedInstance`, `clearResolvedInstances`, `defaultAliases`, `expects`, `getFacadeApplication`, `getFacadeRoot`, `isFake`, `partialMock`, `resolved`, `setFacadeApplication`, `shouldReceive`, `spy`, `swap`.

### Classes that Laravel calls

The provider marks the listed methods as used when the class declares them. Methods from a trait that the class uses also count.

| Class type | Condition | Marked methods |
|---|---|---|
| Console command | extends `Illuminate\Console\Command` | `__construct`, `handle` |
| Job | implements `Illuminate\Contracts\Queue\ShouldQueue` or uses the trait `Illuminate\Foundation\Bus\Dispatchable` | `__construct`, `handle`, `failed`, `middleware`, `retryUntil`, `uniqueId`, `uniqueFor`, `uniqueVia`, `tags`, `backoff`, `displayName`, `messageGroup`, `deduplicationId` |
| Service provider | extends `Illuminate\Support\ServiceProvider` | `__construct`, `register`, `boot` |
| Middleware | has a `handle` method whose first parameter has the native type `Illuminate\Http\Request` | `__construct`, `handle`, `terminate` |
| Notification | extends `Illuminate\Notifications\Notification` | `via`, `toMail`, `toArray`, `toDatabase`, `toBroadcast`, `toVonage`, `toSlack`, `afterSending`, `shouldSend` |
| Queued notification | extends `Illuminate\Notifications\Notification` and implements `Illuminate\Contracts\Queue\ShouldQueue` | `viaConnections`, `viaQueues`, `withDelay`, `withMessageGroups`, `withDeduplicators`, `messageGroup`, `deduplicationId` |
| Form request | extends `Illuminate\Foundation\Http\FormRequest` | `authorize`, `rules`, `messages`, `attributes`, `after`, `validator`, `withValidator`, `prepareForValidation`, `passedValidation`, `failedValidation`, `failedAuthorization` |
| Mailable | extends `Illuminate\Mail\Mailable` | `build`, `content`, `envelope`, `attachments`, `headers` |
| Broadcast event | implements `Illuminate\Contracts\Broadcasting\ShouldBroadcast` | `broadcastWith`, `broadcastAs`, `broadcastWhen`, `broadcastQueue`, `shouldBroadcastNow`, `middleware`, `failed`, `uniqueId`, `uniqueFor`, `uniqueVia` |
| JSON resource | extends `Illuminate\Http\Resources\Json\JsonResource` | `paginationInformation` |
| Notifiable | uses the trait `Illuminate\Notifications\Notifiable` or `Illuminate\Notifications\RoutesNotifications` | methods with a name that starts with `routeNotificationFor` |
| Exception | implements `Throwable` | public `context`, `render`, `report` |

A class can match more than one row.
For example, a notification that implements `ShouldQueue` also matches the job row.

### Test case lifecycle

The provider looks at each non-abstract class that extends `Illuminate\Foundation\Testing\TestCase`.
It collects all traits of the class. This includes the traits of parent classes and the traits of traits.

**Trait hooks.** For each trait, Laravel calls `setUp{Trait}` and `tearDown{Trait}`, where `{Trait}` is the trait name without the namespace.
The provider marks these methods as used when they exist and are not private.

**Database settings.** Laravel reads some properties of the test case with `property_exists()`.
The provider marks these properties as read when the test case uses the trait. The property must not be static.

| Trait in `Illuminate\Foundation\Testing` | Properties |
|---|---|
| `DatabaseTransactions` | `$connectionsToTransact` |
| `RefreshDatabase` | `$connectionsToTransact` |
| `DatabaseTruncation` | `$connectionsToTruncate`, `$tablesToTruncate`, `$exceptTables` |
| `Traits\CanConfigureMigrationCommands` | `$seed`, `$seeder`, `$dropViews`, `$dropTypes` |

`RefreshDatabase`, `DatabaseMigrations` and `DatabaseTruncation` use `CanConfigureMigrationCommands`, so its properties are also read with them.

```php
final class BillingTest extends \Illuminate\Foundation\Testing\TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    protected bool $seed = true; // read

    protected function setUpInteractsWithBilling(): void {} // used

    protected function tearDownInteractsWithBilling(): void {} // used
}
```

The hook or the property can be declared in the test case, in a parent class or in a trait.
A hook or a property of an abstract test case is used only when a concrete child class uses the related trait.

## Notes

- Methods that override or implement a vendor method need no rule here. Examples are `ShouldBroadcast::broadcastOn`, `JsonResource::toArray` and `ValidationRule::validate`. The [vendor provider](../README.md#vendor) marks them as used.
- The provider reads class names and method names only from arguments that PHPStan resolves to constant strings or constant arrays. It does not detect a class name or a method name from a dynamic value.
- For static calls, the provider compares the exact class name. It does not detect a call on a subclass of the facade, or a call through a global alias such as `\Route::get()`.
- The provider does not detect a route that you register on a chained call, for example `Route::middleware('auth')->get(...)`. Such a call runs on `Illuminate\Routing\RouteRegistrar`, which does not implement `Registrar`. A route inside a `Route::group()` closure is detected.
- The class name in a `'Controller@method'` action must be fully qualified. The provider does not add the namespace of a route group.
- The `Event`, `Schedule` and `Gate` rules apply only to static calls. The provider does not detect a call on an instance, for example `$schedule->job(...)`.
- `Event::listen()` is detected only with a class name as the listener. The `[Listener::class, 'method']` and `'Listener@method'` forms are detected only in the `$listen` property.
- `Gate::define()` with a `'Class@method'` string marks nothing.
- `resource` and `apiResource` always mark all listed actions. The provider does not read the `only` and `except` options.
- The auto-discovered listener rule is a heuristic. It applies to every analysed class, not only to classes in a listener directory.
- The middleware rule looks only at the signature of `handle`. The provider does not check that the middleware is registered.
- For ability checks, the provider resolves a policy only from the naming convention. It does not use the `Gate::policy()` mapping, the `$policies` property of `AuthServiceProvider` or the `#[UsePolicy]` attribute.
- An ability check without a model argument marks nothing. The provider also does not read an array of abilities, an enum ability, or a model inside an argument array such as `[$post, $extra]`.
- A usage from a call (route, event, schedule, gate, ability check, real-time facade) starts at the place of the call. If the call is in a dead method, the marked members are transitively dead too.
