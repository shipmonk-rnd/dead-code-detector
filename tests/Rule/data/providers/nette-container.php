<?php

namespace NetteContainerProvider;

class RegisteredScalar // - NetteContainerProvider\RegisteredScalar
{
    public function __construct() {}
}

class RegisteredNamed // name: NetteContainerProvider\RegisteredNamed
{
    public function __construct() {}
}

class RegisteredEntity // entity: NetteContainerProvider\RegisteredEntity(arg)
{
    public function __construct(string $arg) {}
}

class RegisteredViaCreate // viaCreate: { create: NetteContainerProvider\RegisteredViaCreate }
{
    public function __construct() {}
}

class RegisteredViaFactoryKey // viaFactory: { factory: NetteContainerProvider\RegisteredViaFactoryKey }
{
    public function __construct() {}
}

class RegisteredViaClass // viaClass: { class: NetteContainerProvider\RegisteredViaClass }
{
    public function __construct() {}
}

class RegisteredViaType // viaType: { type: NetteContainerProvider\RegisteredViaType }
{
    public function __construct() {}
}

class ServiceParent // not in container, but RegisteredChild inherits its constructor
{
    public function __construct() {}
}

class RegisteredChild extends ServiceParent // child: NetteContainerProvider\RegisteredChild (inherits constructor)
{
}

class ImportedService // imported: { type: NetteContainerProvider\ImportedService, imported: true }
{
    public function __construct() {} // error: Unused NetteContainerProvider\ImportedService::__construct
}

class NotRegistered
{
    public function __construct() {} // error: Unused NetteContainerProvider\NotRegistered::__construct
}

class StaticFactoryService
{
    private function __construct() {}

    public static function create(): self
    {
        return new self();
    }

    public static function notFactory(): void {} // error: Unused NetteContainerProvider\StaticFactoryService::notFactory
}

class StaticFactoryViaCreate
{
    public function __construct(int $arg) {}

    public static function create(int $arg): self
    {
        return new self($arg);
    }
}

class RegisteredWithArgument
{
    public function __construct(InstantiatedArgument $argument) {}
}

class InstantiatedArgument
{
    public function __construct() {}
}

class ImportedWithArgument
{
    public function __construct() {} // error: Unused NetteContainerProvider\ImportedWithArgument::__construct
}

class NotInstantiatedImportedArgument
{
    public function __construct() {} // error: Unused NetteContainerProvider\NotInstantiatedImportedArgument::__construct
}

class InParameters
{
    public function __construct() {} // error: Unused NetteContainerProvider\InParameters::__construct
}

class ExtensionStatement
{
    public function __construct(?string $arg) {}
}

class StaticFactoryWithoutParentheses
{
    private function __construct() {}

    public static function create(): self
    {
        return new self();
    }

    public static function createViaCreateKey(): self
    {
        return new self();
    }

    public static function createViaArrayCallable(): self
    {
        return new self();
    }

    public static function createViaCreateKeyArrayCallable(): self
    {
        return new self();
    }

    public static function register(RegisteredWithArgument $service): void {}
}

class InjectedParent
{
    public function injectParent(): void {}
}

class Injected extends InjectedParent // inject: true
{
    public function injectFoo(): void {}

    protected function injectProtected(): void {} // error: Unused NetteContainerProvider\Injected::injectProtected

    public function notInject(): void {} // error: Unused NetteContainerProvider\Injected::notInject
}

interface InjectedProductFactory
{
    public function create(): InjectedProduct; // error: Unused NetteContainerProvider\InjectedProductFactory::create
}

class InjectedProduct
{
    public function injectFoo(): void {}
}

interface InjectedInterface {}

class InjectedByDecorator implements InjectedInterface // an extension can register it
{
    public function injectFoo(): void {}
}

class NotInjected // registered without inject
{
    public function injectFoo(): void {} // error: Unused NetteContainerProvider\NotInjected::injectFoo
}

interface DecoratedProductFactory
{
    public function create(): DecoratedProduct; // error: Unused NetteContainerProvider\DecoratedProductFactory::create
}

class DecoratedProduct // the decorator of the factory injects into its product
{
    public function injectFoo(): void {}
}

class ParentOutsideOfDecoratedType // not of the type InjectedInterface
{
    public function injectParent(): void {}
}

class DecoratedRegistered extends ParentOutsideOfDecoratedType implements InjectedInterface
{
    protected function injectProtected(): void {} // error: Unused NetteContainerProvider\DecoratedRegistered::injectProtected
}

interface BaseFactory {}

interface ExtendedFactory extends BaseFactory // the decorator of BaseFactory injects into the product
{
    public function create(): ExtendedFactoryProduct; // error: Unused NetteContainerProvider\ExtendedFactory::create
}

class ExtendedFactoryProduct
{
    public function injectFoo(): void {}
}

class NotRegisteredChildOfProduct extends ExtendedFactoryProduct
{
    public function injectBar(): void {} // error: Unused NetteContainerProvider\NotRegisteredChildOfProduct::injectBar
}

interface NotFactory // has more methods than create()
{
    public function create(): NotProduct; // error: Unused NetteContainerProvider\NotFactory::create

    public function other(): void; // error: Unused NetteContainerProvider\NotFactory::other
}

class NotFactoryImplementation implements NotFactory
{
    public static function make(): self
    {
        return new self();
    }

    public function injectFoo(): void {}

    public function create(): NotProduct // error: Unused NetteContainerProvider\NotFactoryImplementation::create
    {
        return new NotProduct();
    }

    public function other(): void {} // error: Unused NetteContainerProvider\NotFactoryImplementation::other
}

class NotProduct
{
    public function injectFoo(): void {} // error: Unused NetteContainerProvider\NotProduct::injectFoo
}

interface ReferencedInterface {}

class ParentOutsideOfReferencedType // not of the type ReferencedInterface
{
    public function injectParent(): void {}
}

class ReferencedByType extends ParentOutsideOfReferencedType implements ReferencedInterface {}
