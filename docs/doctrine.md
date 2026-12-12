# Doctrine

The provider marks the members that Doctrine ORM reads, writes or calls without a visible usage in your code as used.

- **Provider:** [`DoctrineUsageProvider`](../src/Provider/DoctrineUsageProvider.php)
- **Enabled:** automatically, when `doctrine/orm`, `doctrine/event-manager` or `doctrine/doctrine-bundle` is installed
- **Config key:** `shipmonkDeadCode.usageProviders.doctrine`

## Configuration

```neon
parameters:
    shipmonkDeadCode:
        usageProviders:
            doctrine:
                enabled: null # null = autodetect, true / false = force
```

Two features need more setup:

- [DQL `NEW` operator](#dql-new-operator) needs [phpstan-doctrine](https://github.com/phpstan/phpstan-doctrine) with `objectManagerLoader`:

```neon
includes:
    - vendor/phpstan/phpstan-doctrine/extension.neon

parameters:
    doctrine:
        objectManagerLoader: tests/object-manager.php # must return an EntityManagerInterface or a ManagerRegistry
```

- [Listeners in the Symfony container XML](#listeners-in-the-symfony-container-xml) need the [Symfony provider](symfony.md) and a container XML.

## Detected usages

### Mapped properties

The provider marks a property with an attribute from the `Doctrine\ORM\Mapping` namespace as read and as written.
Examples of such attributes are `#[Column]`, `#[Id]`, `#[ManyToOne]` and `#[Embedded]`.

```php
#[ORM\Entity]
class Invoice
{
    #[ORM\Id]
    #[ORM\Column]
    private int $id; // read and written

    private string $note; // no mapping attribute, the provider does not mark it
}
```

### Enum columns

The `enumType` argument of `#[Column]` marks all cases of that enum as used.
Doctrine creates the cases from the database values.

```php
#[ORM\Column(enumType: InvoiceStatus::class)] // all cases of InvoiceStatus are used
private InvoiceStatus $status;
```

The provider does not mark the constants of the enum.

### Lifecycle callbacks

The provider marks a method with one of these attributes as used:
`#[PrePersist]`, `#[PostPersist]`, `#[PreUpdate]`, `#[PostUpdate]`, `#[PreRemove]`, `#[PostRemove]`, `#[PreFlush]`, `#[PostLoad]`.

The provider does not check that the class has `#[HasLifecycleCallbacks]`.

### Entity repositories

The provider marks the constructor of each class that extends `Doctrine\ORM\EntityRepository` as used.
Doctrine or the Symfony container creates the repository.

### Listener attributes

| Attribute | Method that is marked as used |
|---|---|
| `#[AsEntityListener(event: 'postUpdate', method: 'afterUpdate')]` | The method from the `method` argument (`afterUpdate`). |
| `#[AsDoctrineListener(event: 'postGenerateSchema')]` | The method with the name of the event, and `__invoke`. |
| `#[AutoconfigureTag('doctrine.event_listener', ['event' => 'preSoftDelete'])]` | The method with the name of the event, and `__invoke`. |

- All three attributes are repeatable. The provider reads each of them.
- The event can be a custom event. It does not have to be a Doctrine ORM event.
- `#[AsEntityListener]` without `method` has no rule of its own. The [name heuristic](#listener-methods-by-name) marks its method when the method has the name of an ORM event.
- The provider ignores a `method` key in the tag attributes of `#[AutoconfigureTag]`. Symfony ignores it too.
- `#[AutoconfigureTag]` with a different tag name is not a Doctrine listener.

```php
#[AsDoctrineListener(event: 'postPersist')]
#[AsDoctrineListener(event: 'postUpdate')]
final class SearchIndexListener
{
    public function postPersist(): void {} // used
    public function postUpdate(): void {} // used
    public function reindexAll(): void {} // not marked
}
```

### Listener methods by name

The provider marks a method as used when it has the name of a Doctrine event.
This rule applies to all classes. The provider does not check that the class is a registered listener.

The names are:
`preRemove`, `postRemove`, `prePersist`, `postPersist`, `preUpdate`, `postUpdate`, `postLoad`, `loadClassMetadata`, `onClassMetadataNotFound`, `preFlush`, `onFlush`, `postFlush`, `onClear`, `postGenerateSchemaTable`, `postGenerateSchema`.

The comparison ignores the letter case.

### Event subscribers

The provider reads each `return` of `getSubscribedEvents()` in a class that implements `Doctrine\Common\EventSubscriber`.
Each constant string value in the returned array marks the method with that name as used.

```php
final class AuditSubscriber implements EventSubscriber
{
    public function getSubscribedEvents(): array
    {
        return [Events::onFlush, 'invoiceSent'];
    }

    public function onFlush(): void {} // used
    public function invoiceSent(): void {} // used
}
```

The method can also be in a child class of the subscriber.

### DQL `NEW` operator

Doctrine calls the constructor of each class in a DQL `NEW` expression.
The provider marks these constructors as used. Nested `NEW` expressions are included.

```php
$em->createQuery('SELECT NEW App\Dto\UserDto(u.id, u.name) FROM App\Entity\User u'); // UserDto::__construct is used

$em->createQueryBuilder()
    ->select('NEW App\Dto\UserDto(u.id, u.name)')
    ->from(User::class, 'u')
    ->getQuery(); // UserDto::__construct is used
```

How it works:

- The provider looks at calls of methods with the name `createQuery` or `getQuery`.
- It takes the DQL from the `Query` type that phpstan-doctrine infers for the call. A call with more possible DQL strings marks the constructors of all of them.
- It parses the DQL with the entity manager from `objectManagerLoader` and reads the `SELECT` clause.

The provider does not mark the constructor when:

- phpstan-doctrine is not installed, or its `extension.neon` is not included, or `objectManagerLoader` is not set, or the loader gives no ORM entity manager.
- phpstan-doctrine cannot infer the DQL. Examples are a DQL string that is not constant and a `QueryBuilder` that comes from a parameter.
- The DQL is not valid. phpstan-doctrine reports such DQL.

The usage belongs to the place of the call. If the method with the call is dead, the constructor is transitively dead.

### Listeners in the Symfony container XML

The [Symfony provider](symfony.md) implements this rule. It must be enabled and it must know the container XML.
You give it the XML with `symfony.containerXmlPath` of [phpstan-symfony](https://github.com/phpstan/phpstan-symfony) or with `shipmonkDeadCode.usageProviders.symfony.containerXmlPaths`.

For each service with a `doctrine.event_listener` tag, the Symfony provider marks the method with the name of the `event` attribute as used.

```xml
<service id="App\SoftDeleteListener" class="App\SoftDeleteListener">
    <tag name="doctrine.event_listener" event="preSoftDelete"/> <!-- App\SoftDeleteListener::preSoftDelete is used -->
</service>
```

This rule finds listeners that you register in YAML or PHP service config.
The provider skips services that are abstract, synthetic or tagged with `container.error` or `container.excluded`.

### `repositoryMethod` of `#[UniqueEntity]`

The [Symfony provider](symfony.md) implements this rule too.
It marks the `repositoryMethod` of `#[UniqueEntity]` as used in the class from `repositoryClass` of `#[Entity]`.

```php
#[UniqueEntity(fields: ['name'], repositoryMethod: 'findByUniqueName')]
#[ORM\Entity(repositoryClass: CompanyRepository::class)] // CompanyRepository::findByUniqueName is used
class Company {}
```

Both `repositoryMethod` and `repositoryClass` must be named arguments.
`#[UniqueEntity]` is repeatable. The provider reads each `repositoryMethod`.
The provider ignores the `entityClass` argument of `#[UniqueEntity]`. It always uses the `repositoryClass` of the class that has the attribute.

## Notes

- The provider reads the mapping only from attributes. It does not read XML mapping, YAML mapping or docblock annotations.
- The name heuristic can hide a dead method. A method with the name `postUpdate` is never reported, also in a class that is not a listener.
- A method that overrides a method from `vendor` is not handled here. Examples are `EventSubscriber::getSubscribedEvents` and the methods of a custom DBAL type. The [vendor provider](../README.md#vendor) marks them as used.
- The detector never reports `__invoke` as dead, see [Limitations](../README.md#limitations).
