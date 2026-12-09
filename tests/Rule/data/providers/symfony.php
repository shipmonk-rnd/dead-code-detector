<?php declare(strict_types = 1);

namespace Symfony;

use Doctrine\ORM\Mapping\Entity;
use ShipMonk\Logging\Logger;
use ShipMonk\Logging\StaticLogger;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Interact;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\Attribute\TaggedIterator;
use Symfony\Component\DependencyInjection\Attribute\TaggedLocator;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Symfony\Component\HttpKernel\Event\FilterControllerEvent;
use Symfony\Component\HttpKernel\Event\GetResponseForExceptionEvent;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Service\Attribute\Required;
use Symfony\Component\Validator\Constraints as Assert;

class SomeController {

    #[Route('/some', name: 'some')]
    public function getAction(): void {
    }

    #[Required]
    private function setDependency(): void
    {
    }

    #[Unknown]
    public function dead(): void // error: Unused Symfony\SomeController::dead
    {
    }

}

#[AsCommand(name: 'app:create-user')]
class CreateUserCommand extends Command {

    public function __construct() {
        parent::__construct();
    }

    #[Interact]
    public function prompt() {
    }
}

class UserCommands {

    public function __construct() {}

    #[AsCommand(name: 'app:update-user')]
    public function update() {
    }

    #[AsCommand(name: 'app:user-mode')]
    public function mode(#[\Symfony\Component\Console\Attribute\Argument] MethodCommandMode $mode): int {
        return 0;
    }

    #[AsCommand(name: 'app:user-import')]
    public function import(
        #[\Symfony\Component\Console\Attribute\MapInput] MethodCommandInput $input,
    ): int {
        return 0;
    }

    #[AsCommand(name: 'app:user-default-mode')]
    public function defaultMode(MethodCommandDefaultMode $mode = MethodCommandDefaultMode::Used): int { // no #[Argument], only the default value is passed
        return 0;
    }

    #[AsCommand(name: 'app:user-import-optional')]
    public function importOptional(
        #[\Symfony\Component\Console\Attribute\MapInput] ?MethodCommandOptionalInput $input,
    ): int {
        return 0;
    }

    #[Interact]
    public function askUser() {
    }

    public function dead() {} // error: Unused Symfony\UserCommands::dead

    public function notACommand(MethodCommandUnusedMode $mode, #[\Symfony\Component\Console\Attribute\MapInput] MethodCommandUnusedInput $input): void {} // error: Unused Symfony\UserCommands::notACommand
}

enum MethodCommandMode: string {
    case Dry = 'dry';
    case Wet = 'wet';
}

enum MethodCommandDefaultMode: string {
    case Used = 'used';
    case Unused = 'unused'; // error: Unused Symfony\MethodCommandDefaultMode::Unused
}

enum MethodCommandUnusedMode: string {
    case A = 'a'; // error: Unused Symfony\MethodCommandUnusedMode::A
}

class MethodCommandInput {
    #[\Symfony\Component\Console\Attribute\Argument]
    public string $file;

    #[Interact]
    public function askFile(): void {}
}

class MethodCommandOptionalInput {
    #[\Symfony\Component\Console\Attribute\Argument]
    public string $file;
}

class MethodCommandUnusedInput {
    #[\Symfony\Component\Console\Attribute\Argument]
    public string $file; // error: Property Symfony\MethodCommandUnusedInput::$file is never read // error: Property Symfony\MethodCommandUnusedInput::$file is never written

    #[Interact]
    public function askFile(): void {} // error: Unused Symfony\MethodCommandUnusedInput::askFile
}

abstract class InheritedInvokeParent {
    public function __invoke(#[\Symfony\Component\Console\Attribute\Argument] InheritedInvokeMode $mode): int {
        return 0;
    }
}

#[AsCommand('app:inherited-invoke')]
class InheritedInvokeCommand extends InheritedInvokeParent {
}

enum InheritedInvokeMode: string {
    case On = 'on';
}

abstract class MethodCommandsParent {

    public function __construct() {}

    #[Interact]
    public function askParent() {}
}

class ChildMethodCommands extends MethodCommandsParent {

    #[AsCommand(name: 'app:child')]
    public function run() {}
}

abstract class InheritedMethodCommandParent {

    public function __construct() {} // error: Unused Symfony\InheritedMethodCommandParent::__construct

    #[AsCommand(name: 'app:inherited-method')]
    public function run() {}
}

class InheritedMethodCommand extends InheritedMethodCommandParent {

    public function __construct() {}

    #[Interact]
    public function askChild() {}
}

class PrivateMethodCommand {

    public function __construct() {} // error: Unused Symfony\PrivateMethodCommand::__construct

    #[AsCommand(name: 'app:private')]
    private function run() {} // the autoconfiguration reads only public methods

    #[Interact]
    public function ask() {} // error: Unused Symfony\PrivateMethodCommand::ask
}

class ConstructorAsCommand {

    #[AsCommand(name: 'app:constructor')]
    public function __construct() {}

    #[Interact]
    public function ask() {} // error: Unused Symfony\ConstructorAsCommand::ask
}

class MethodCommandWithPlainInvoke {

    #[AsCommand(name: 'app:with-plain-invoke')]
    public function run() {}

    public function __invoke(#[\Symfony\Component\Console\Attribute\Argument] PlainInvokeMode $mode): int { // not a command without a class-level #[AsCommand]
        return 0;
    }
}

enum PlainInvokeMode: string {
    case On = 'on'; // error: Unused Symfony\PlainInvokeMode::On
}

class NotACommand {

    public function __construct() {} // error: Unused Symfony\NotACommand::__construct

    #[Interact]
    public function askUser() {} // error: Unused Symfony\NotACommand::askUser
}

class LegacyNamedCommand extends Command { // no #[AsCommand], name passed to parent constructor

    public function __construct() {
        parent::__construct('app:legacy-named');
    }

    public function __invoke(): int {
        return 0;
    }

    #[Interact]
    public function askMissing() {
    }
}

class FooBundle extends Bundle {
    public function __construct() {
    }
}

class SomeSubscriber implements EventSubscriberInterface
{

    public function string(): void
    {
    }

    public function stringInArray(): void
    {
    }

    public function stringInArrayArray(): void
    {
    }

    public function onNonsense(): void // error: Unused Symfony\SomeSubscriber::onNonsense
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'kernel.exception' => 'string',
            'kernel.controller' => ['stringInArray', 1],
            'kernel.request' => [['stringInArrayArray', 0]],
        ];
    }

}

#[AsController]
class HelloController
{
    public function __construct() {}
}

#[AsCommand('name')]
class HelloCommand
{
    public function __construct() {}
}

enum InvokableCommandMode: string {
    case Dry = 'dry';
    case Wet = 'wet';
}

enum InvokableCommandUnused: string {
    case A = 'a';
    case B = 'b'; // error: Unused Symfony\InvokableCommandUnused::B
}

enum InvokableCommandModeViaExtend: string {
    case Fast = 'fast';
    case Slow = 'slow';
}

#[AsCommand('app:invokable')]
class InvokableCommand
{
    public function __invoke(#[\Symfony\Component\Console\Attribute\Argument] InvokableCommandMode $mode): int
    {
        InvokableCommandUnused::A;
        return 0;
    }
}

class InvokableCommandViaExtend extends Command
{
    public function __invoke(#[\Symfony\Component\Console\Attribute\Option] InvokableCommandModeViaExtend $mode = InvokableCommandModeViaExtend::Fast): int
    {
        return 0;
    }
}

enum InvokableCommandNullableMode: string {
    case A = 'a'; // error: Unused Symfony\InvokableCommandNullableMode::A
}

#[AsCommand('app:invokable-nullable')]
class InvokableCommandWithoutArgument
{
    public function __invoke(?InvokableCommandNullableMode $mode): int // no #[Argument], always null
    {
        return 0;
    }
}

class DicClassParent { // not present in DIC, but ctor is not dead
    public function __construct() {}
}

class DicClass1 extends DicClassParent {
    public function calledViaDic(): void {}
    public function calledViaDicFactory(): void {}
}

class DicClass2 {
    public function __construct() {}
    public function calledViaDicFactory(): void {}
    public function calledViaAnonymousServiceFactory(): void {}
}

class DicClass3 {
    public function __construct() {}
    public function create(): self {
        return new self();
    }
}

class DicClass4 {
    public function __construct() {}
}

class DicDoctrineListener {
    public function __construct() {}
    public function preSoftDelete(): void {}
    public function notAnEvent(): void {} // error: Unused Symfony\DicDoctrineListener::notAnEvent
}

class DicOtherTagListener {
    public function __construct() {}
    public function preSoftDelete(): void {} // error: Unused Symfony\DicOtherTagListener::preSoftDelete
}

class DicErroredService {
    public function __construct(string $name) {} // error: Unused Symfony\DicErroredService::__construct
}

class DicExcludedService {
    public function __construct() {} // error: Unused Symfony\DicExcludedService::__construct
}

class DicSyntheticService {
    public function __construct() {} // error: Unused Symfony\DicSyntheticService::__construct
}

class DicAbstractService {
    public function __construct() {} // error: Unused Symfony\DicAbstractService::__construct
}

class Sftp {
    const RETRY_LIMIT = 3; // used in yaml via !php/const
}

class ModelValidator
{
    public static function validate(): void {}
}

#[Assert\Callback([ModelValidator::class, 'validate'])]
#[Assert\Callback('validateBar')]
#[Assert\Callback(callback: 'validateBaz')]
class ValidatedModel
{
    #[Assert\Callback]
    public function validateFoo(): void {}

    public function validateBar(): void {}

    public function validateBaz(): void {}
}


#[UniqueEntity(fields: ['name'], repositoryMethod: 'findByUniqueName')]
#[Entity(repositoryClass: CompanyRepository::class)]
class Company {}

class CompanyRepository {
    public function findByUniqueName(): void {}
}

#[UniqueEntity(fields: ['email'], repositoryMethod: 'findByUniqueEmail')]
#[UniqueEntity(fields: ['slug'], repositoryMethod: 'findByUniqueSlug')]
#[Entity(repositoryClass: OrganizationRepository::class)]
class Organization {}

class OrganizationRepository {
    public function findByUniqueEmail(): void {}
    public function findByUniqueSlug(): void {}
}

enum ViolationSeverity {
    case Error;
}

#[UniqueEntity(fields: ['code'], repositoryMethod: 'findByUniqueCode', payload: ['severity' => ViolationSeverity::Error])]
#[UniqueEntity(['name'], null, null, null, null, 'findByUniqueName')]
#[Entity(repositoryClass: WarehouseRepository::class)]
class Warehouse {}

class WarehouseRepository {
    public function findByUniqueCode(): void {}
    public function findByUniqueName(): void {}
}

class SomeController3 {

    #[Route('/tagged', name: 'tagged')]
    public function getAction(
        #[TaggedIterator(TaggedInterface::class, defaultIndexMethod: 'getIndex')]
        $iterator,
        #[TaggedLocator(TaggedInterface::class, defaultIndexMethod: 'getKey')]
        $locator
    ): void {
    }

}

interface TaggedInterface {
    public function getIndex(): string;
    public function getKey(): string;
}

class SomeController4 {

    #[Route('/implicit-priority', name: 'implicit_priority')]
    public function getAction(
        #[TaggedIterator(ImplicitPriorityInterface::class)]
        $iterator,
        #[TaggedIterator(IndexedPriorityInterface::class, indexAttribute: 'key')]
        $indexedIterator,
        #[TaggedLocator(LocatorPriorityInterface::class)]
        $locator
    ): void {
    }

}

interface ImplicitPriorityInterface {}

class ImplicitPriorityHandler implements ImplicitPriorityInterface {
    public static function getDefaultPriority(): int { return 10; }
    public static function getPriority(): int { return 10; } // error: Unused Symfony\ImplicitPriorityHandler::getPriority
}

interface IndexedPriorityInterface {}

class IndexedPriorityHandler implements IndexedPriorityInterface {
    public static function getDefaultPriority(): int { return 10; } // error: Unused Symfony\IndexedPriorityHandler::getDefaultPriority
}

interface LocatorPriorityInterface {}

class LocatorPriorityHandler implements LocatorPriorityInterface {
    public static function getDefaultPriority(): int { return 10; } // error: Unused Symfony\LocatorPriorityHandler::getDefaultPriority
}

class UntaggedPriorityHandler {
    public static function getDefaultPriority(): int { return 10; } // error: Unused Symfony\UntaggedPriorityHandler::getDefaultPriority
}

#[Autoconfigure(constructor: 'create')]
class AutoconfiguredFactory {
    public static function create(): self {
        return new self();
    }
}

#[Autoconfigure(calls: [['setLogger']])]
class AutoconfiguredWithCalls {
    public function setLogger(): void {}
    public function dead(): void {} // error: Unused Symfony\AutoconfiguredWithCalls::dead
}

#[Autoconfigure(calls: [['setCache' => ['@redis_cache']]])]
class AutoconfiguredWithCallsKeyFormat {
    public function setCache(): void {}
    public function dead(): void {} // error: Unused Symfony\AutoconfiguredWithCallsKeyFormat::dead
}

class RequiredPropertyService {
    #[Required]
    public object $dependency; // error: Property Symfony\RequiredPropertyService::$dependency is never read

    public object $unused; // error: Property Symfony\RequiredPropertyService::$unused is never read // error: Property Symfony\RequiredPropertyService::$unused is never written
}

class ImportInput {
    #[\Symfony\Component\Console\Attribute\Argument]
    public string $file;

    #[\Symfony\Component\Console\Attribute\Option]
    public bool $force = false;

    public string $notAnInput; // error: Property Symfony\ImportInput::$notAnInput is never read // error: Property Symfony\ImportInput::$notAnInput is never written

    #[Interact]
    public function askForConfirmation(): void {}
}

#[AsCommand(name: 'app:import')]
class ImportCommand extends Command {
    public function __invoke(
        #[\Symfony\Component\Console\Attribute\MapInput] ImportInput $input,
    ): int {
        echo $input->file;
        return 0;
    }
}

abstract class BaseImportInput {
    #[\Symfony\Component\Console\Attribute\Option]
    public bool $dryRun = false;

    public string $notAnInputInBase; // error: Property Symfony\BaseImportInput::$notAnInputInBase is never read // error: Property Symfony\BaseImportInput::$notAnInputInBase is never written

    #[Interact]
    public function askBase(): void {}
}

class ExtendedImportInput extends BaseImportInput {
    #[\Symfony\Component\Console\Attribute\Argument]
    public string $source;
}

#[AsCommand(name: 'app:import-extended')]
class ExtendedImportCommand extends Command {
    public function __invoke(
        #[\Symfony\Component\Console\Attribute\MapInput] ExtendedImportInput $input,
    ): int {
        echo $input->source;
        return 0;
    }
}

class InheritedInvokeInput {
    #[\Symfony\Component\Console\Attribute\Argument]
    public string $file;

    #[Interact]
    public function askFile(): void {}
}

abstract class InheritedInvokeMapInputParent {
    public function __invoke(
        #[\Symfony\Component\Console\Attribute\MapInput] InheritedInvokeInput $input,
    ): int {
        return 0;
    }
}

#[AsCommand(name: 'app:import-inherited')]
class InheritedInvokeMapInputCommand extends InheritedInvokeMapInputParent {
}

class NotACommandInvokeInput {
    #[\Symfony\Component\Console\Attribute\Argument]
    public string $file; // error: Property Symfony\NotACommandInvokeInput::$file is never read // error: Property Symfony\NotACommandInvokeInput::$file is never written
}

abstract class NotACommandInvokeParent {
    public function __invoke(
        #[\Symfony\Component\Console\Attribute\MapInput] NotACommandInvokeInput $input,
    ): int {
        return 0;
    }
}

abstract class InheritedInteractParent {
    public function __invoke(): int {
        return 0;
    }

    #[Interact]
    public function askInherited(): void {}
}

#[AsCommand('app:inherited-interact')]
class InheritedInteractCommand extends InheritedInteractParent {
}

abstract class NotACommandInteractParent {
    #[Interact]
    public function askNothing(): void {} // error: Unused Symfony\NotACommandInteractParent::askNothing
}

class OrphanedInput {
    #[\Symfony\Component\Console\Attribute\Argument]
    public string $name; // error: Property Symfony\OrphanedInput::$name is never read // error: Property Symfony\OrphanedInput::$name is never written

    #[Interact]
    public function askSomething(): void {} // error: Unused Symfony\OrphanedInput::askSomething
}

class NestedFiltersInput {
    #[\Symfony\Component\Console\Attribute\Argument]
    public string $tag;

    #[\Symfony\Component\Console\Attribute\Option]
    public bool $strict = false;

    public string $notAnInput; // error: Property Symfony\NestedFiltersInput::$notAnInput is never read // error: Property Symfony\NestedFiltersInput::$notAnInput is never written

    #[Interact]
    public function askForTag(): void {}

    public function deadOnNested(): void {} // error: Unused Symfony\NestedFiltersInput::deadOnNested
}

class WrappedImportInput {
    #[\Symfony\Component\Console\Attribute\Argument]
    public string $name;

    #[\Symfony\Component\Console\Attribute\MapInput]
    public NestedFiltersInput $filters;
}

#[AsCommand(name: 'app:import-wrapped')]
class WrappedImportCommand extends Command {
    public function __invoke(
        #[\Symfony\Component\Console\Attribute\MapInput] WrappedImportInput $input,
    ): int {
        echo $input->name;
        echo $input->filters->tag;
        return 0;
    }
}

class EventListenerOnMethodNotInDic
{
    public function __construct() {} // ctor required to invoke the #[AsEventListener] method below

    #[AsEventListener]
    public function __invoke(object $event): void {}
}

#[AsEventListener]
class EventListenerOnClassNotInDic
{
    public function __construct() {} // ctor required to invoke the listener

    public function __invoke(object $event): void {}
}
