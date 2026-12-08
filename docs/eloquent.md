# Eloquent

The provider marks the methods that Eloquent calls on your models, factories, seeders, migrations and observers as used.

- **Provider:** [`EloquentUsageProvider`](../src/Provider/EloquentUsageProvider.php)
- **Enabled:** automatically, when `illuminate/database` is installed
- **Config key:** `shipmonkDeadCode.usageProviders.eloquent`

## Configuration

```neon
parameters:
    shipmonkDeadCode:
        usageProviders:
            eloquent:
                enabled: null # null = autodetect, true / false = force
```

## Detected usages

The provider checks each method in the class that declares it.
The visibility of the method does not matter.
The provider ignores the case of the method names in the tables below.

### Models

The provider marks these methods of classes that extend `Illuminate\Database\Eloquent\Model`:

| Method | Condition |
|---|---|
| Constructor | Always |
| `boot`, `booted`, `casts`, `newFactory` | The name is an exact match |
| Query scope | The name starts with `scope` and continues with at least one character, for example `scopeActive` |
| Relationship | The native return type is a class from the `Illuminate\Database\Eloquent\Relations` namespace, for example `HasMany` |
| Attribute accessor | The native return type is `Illuminate\Database\Eloquent\Casts\Attribute` |
| Legacy accessor or mutator | The name has the form `get{Name}Attribute` or `set{Name}Attribute`, and `{Name}` is not empty |

```php
class User extends Model
{
    protected function casts(): array {} // used

    public function scopeActive(Builder $query): void {} // used

    public function posts(): HasMany {} // used, the return type is a relation

    protected function firstName(): Attribute {} // used

    public function getLastNameAttribute(): string {} // used

    public function setLastNameAttribute(string $value): void {} // used

    public function getSomethingElse(): string {} // not marked
}
```

### Factories, seeders and migrations

| Parent class | Marked methods |
|---|---|
| `Illuminate\Database\Eloquent\Factories\Factory` | `definition`, `configure` |
| `Illuminate\Database\Seeder` | `run` |
| `Illuminate\Database\Migrations\Migration` | `up`, `down` |

```php
class UserFactory extends Factory
{
    public function definition(): array {} // used

    public function configure(): static {} // used
}

class DatabaseSeeder extends Seeder
{
    public function run(): void {} // used
}
```

### Observers

The provider finds observer classes in two places:

- A static call of `observe` on a model class. The argument is a class name or an array of class names.
- The `#[ObservedBy]` attribute on a model class. The argument is a class name or an array of class names.

For each observer class, the provider marks the constructor and these event methods as used:

`creating`, `created`, `updating`, `updated`, `saving`, `saved`, `deleting`, `deleted`, `restoring`, `restored`, `replicating`, `retrieved`, `forceDeleting`, `forceDeleted`, `trashed`

The provider marks only these methods. It does not mark the methods for custom events from the `$observables` property of the model.

```php
#[ObservedBy(PostObserver::class)] // PostObserver::__construct and its event methods are used
class Post extends Model {}

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        User::observe(UserObserver::class); // UserObserver::__construct and its event methods are used
        User::observe([AuditObserver::class]);
    }
}

class UserObserver
{
    public function created(User $user): void {} // used

    public function notify(User $user): void {} // not marked, it is not an event method
}
```

The usages from `observe()` start at the call.
Thus, when the method that contains the call is dead, the observer methods are transitively dead too.
The usages from `#[ObservedBy]` do not depend on other code.

## Notes

- A relationship and an attribute accessor need a native return type. The return type must be one class name, `?T` included. The provider does not read PHPDoc types and other union types.
- A relationship method with a custom relation class as its return type is detected only when that class is in the `Illuminate\Database\Eloquent\Relations` namespace.
- The provider detects a query scope only by the `scope` name prefix. It does not detect the `#[Scope]` attribute.
- The provider matches `boot` and `booted` by their exact names. It does not mark the hooks of model traits, for example `bootHasUuid`, `initializeHasUuid` or a method with the `#[Boot]` or `#[Initialize]` attribute.
- The provider reads the argument of `observe()` only when it is a class name string such as `UserObserver::class`, or an array of such strings. It does not detect an observer that the code passes as an object.
- Other methods that override a method from `vendor` are not listed here, for example `toArray` of a model or `get` and `set` of a `CastsAttributes` class. The [vendor provider](../README.md#vendor) marks them as used.
- The [Laravel provider](laravel.md) covers the other parts of the framework.
