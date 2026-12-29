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

    public static function createMixedCase(): self
    {
        return new self();
    }

    public static function register(RegisteredWithArgument $service): void {}
}

class ServiceWithMethodsParent
{
    public function createInParent(): void {}
}

class ServiceWithMethods extends ServiceWithMethodsParent
{
    public function __construct() {}

    public function create(): void {}

    public function createWithArgument(int $arg): void {}

    public function createViaArrayCallable(): void {}

    public function register(): void {}

    public function registerWithArgument(RegisteredWithServiceSetup $service): void {}

    public function createInExtension(): void {}

    public function notCalledByExtension(): void {} // error: Unused NetteContainerProvider\ServiceWithMethods::notCalledByExtension

    public function notCalled(): void {} // error: Unused NetteContainerProvider\ServiceWithMethods::notCalled

    public static function createStatic(): void {}

    public function createMixedCase(): void {}

    public function createChained(): ServiceWithMethodsForChain
    {
        return new ServiceWithMethodsForChain();
    }
}

class RegisteredWithServiceSetup
{
    public function __construct() {}
}

interface TypedService
{
    public function createViaType(): void;
}

class TypedServiceImplementation implements TypedService
{
    public function __construct() {}

    public function createViaType(): void {}
}

class NotRegisteredTypedServiceImplementation implements TypedService // not in the configured files, an extension can register it
{
    public function createViaType(): void {}

    public function notCalled(): void {} // error: Unused NetteContainerProvider\NotRegisteredTypedServiceImplementation::notCalled
}

class TypedServiceMethodParent // not of the type TypedService
{
    public function createViaType(): void {}
}

class TypedServiceImplementationWithInheritedMethod extends TypedServiceMethodParent implements TypedService
{
    public function __construct() {}
}

class TypedServiceOutsideConfig
{
    public function createViaType(): void {}
}

class NotRegisteredService
{
    public function create(): void {} // error: Unused NetteContainerProvider\NotRegisteredService::create
}

class TypedServiceWithBackslash
{
    public function createViaType(): void {}
}

class ServiceWithMethodsForChain
{
    // called by Nette DI, but only the first method of a chain is detected
    public function notCalledInChain(): void {} // error: Unused NetteContainerProvider\ServiceWithMethodsForChain::notCalledInChain
}

class ImportedWithMethods
{
    public function create(): void {}
}

class TypeWithFactory
{
    public function create(): void {}
}

interface GeneratedFactory
{
    public function create(): GeneratedFactoryProduct;
}

class GeneratedFactoryProduct
{
    public function __construct() {}

    public function create(): void {} // error: Unused NetteContainerProvider\GeneratedFactoryProduct::create
}

class SelfSetup
{
    public function setFoo(int $foo): void {}

    public function setBar(): void {}

    public function setBaz(int $baz): void {}

    public function getForArgument(): void {}

    public function getForChain(): void {}

    public function notSetUp(): void {} // error: Unused NetteContainerProvider\SelfSetup::notSetUp
}

class AnonymousSelfSetup
{
    public function __construct() {}

    public function setFoo(): void {}
}

class DecoratedService
{
    public function setDecorated(): void {}
}

class DefinedInFirstFile
{
    public function create(): void {}
}

class DefinedInOtherFile extends DefinedInFirstFile
{
    public function __construct() {}

    public function create(): void {}
}

class RemovedInOtherFile
{
    public function __construct() {}

    public function create(): void {} // error: Unused NetteContainerProvider\RemovedInOtherFile::create
}

class AlteredByType // registered by an extension, the `@NetteContainerProvider\AlteredByType` key alters it
{
    public function setFoo(): void {}

    public function setBar(): void {}

    public function notSetUp(): void {} // error: Unused NetteContainerProvider\AlteredByType::notSetUp
}

interface GeneratedFactoryWithSetup
{
    public function create(): GeneratedFactoryWithSetupProduct;
}

class GeneratedFactoryWithSetupProduct
{
    public function __construct() {}

    public function setFoo(int $foo): void {}

    public function setBar(): void {}

    public function notSetUp(): void {} // error: Unused NetteContainerProvider\GeneratedFactoryWithSetupProduct::notSetUp
}

interface GeneratedFactoryWithoutCreate
{
    public function create(): GeneratedFactoryWithoutCreateProduct;
}

class GeneratedFactoryWithoutCreateProduct // the product is the return type of GeneratedFactoryWithoutCreate::create()
{
    public function __construct() {}

    public function setFoo(): void {}

    public function notSetUp(): void {} // error: Unused NetteContainerProvider\GeneratedFactoryWithoutCreateProduct::notSetUp
}

interface DecoratedInterface
{
    public function setDecorated(): void;
}

class DecoratedOutsideConfig implements DecoratedInterface // not in the configured files, an extension can register it
{
    public function setDecorated(): void {}

    public function notSetUp(): void {} // error: Unused NetteContainerProvider\DecoratedOutsideConfig::notSetUp
}

class ProductsFactory
{
    public static function createStatic(): StaticFactoryProduct
    {
        return new StaticFactoryProduct();
    }

    public function createAnonymous(): AnonymousFactoryProduct
    {
        return new AnonymousFactoryProduct();
    }

    public function createNullable(): ?NullableProduct
    {
        return new NullableProduct();
    }

    public function createInterface(): ProductInterface
    {
        return new ProductImplementation();
    }
}

class StaticFactoryProduct
{
    public function setFoo(): void {}

    public function createNext(): NextProduct
    {
        return new NextProduct();
    }

    public function notCalled(): void {} // error: Unused NetteContainerProvider\StaticFactoryProduct::notCalled
}

class NextProduct
{
    public function createLast(): LastProduct
    {
        return new LastProduct();
    }
}

class LastProduct
{
    public function call(): void {}

    public function notCalled(): void {} // error: Unused NetteContainerProvider\LastProduct::notCalled
}

class AnonymousFactoryProduct
{
    public function setFoo(): void {}

    public function notCalled(): void {} // error: Unused NetteContainerProvider\AnonymousFactoryProduct::notCalled
}

interface ProductInterface
{
    public function setFoo(): void;
}

class ProductImplementation implements ProductInterface // the container knows only the type ProductInterface
{
    public function setFoo(): void {}

    public function notCalled(): void {} // error: Unused NetteContainerProvider\ProductImplementation::notCalled
}

class ReplacedService
{
    public function create(): void {} // error: Unused NetteContainerProvider\ReplacedService::create
}

class ReplacingService
{
    public function setFoo(): void {}

    public function create(): void {}
}

interface FactorySetUpInOtherFile
{
    public function create(): ProductSetUpInOtherFile; // error: Unused NetteContainerProvider\FactorySetUpInOtherFile::create
}

class ProductSetUpInOtherFile
{
    public function setFoo(): void {}

    public function notSetUp(): void {} // error: Unused NetteContainerProvider\ProductSetUpInOtherFile::notSetUp
}

interface DecoratedFactory
{
    public function create(): DecoratedFactoryProduct; // error: Unused NetteContainerProvider\DecoratedFactory::create
}

class DecoratedFactoryProduct
{
    public function setFoo(): void {}
}

class AliasedService
{
    public function setFoo(): void {}

    public function create(): void {}

    public function notCalled(): void {} // error: Unused NetteContainerProvider\AliasedService::notCalled
}

class NullableProduct
{
    public function setFoo(): void {}
}

interface HandWrittenFactory // has only create() like a generated factory, but a class implements it
{
    public function create(): HandWrittenFactoryProduct;
}

class HandWrittenFactoryProduct
{
}

class HandWrittenFactoryImplementation implements HandWrittenFactory // not in the configured files, an extension can register it
{
    public function create(): HandWrittenFactoryProduct
    {
        return new HandWrittenFactoryProduct();
    }

    public function setFoo(): void {}

    public function notSetUp(): void {} // error: Unused NetteContainerProvider\HandWrittenFactoryImplementation::notSetUp
}
