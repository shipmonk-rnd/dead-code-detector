<?php declare(strict_types = 1);

namespace DeadClassProviders;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Attribute\AsCommand;

abstract class BaseTest extends TestCase
{
    public function testSomething(): void
    {
    }
}

final class OnlyInheritingTest extends BaseTest
{
}

abstract class NeverExtendedTest extends TestCase // error: Unused class DeadClassProviders\NeverExtendedTest
{
    public function testSomething(): void // error: Unused DeadClassProviders\NeverExtendedTest::testSomething
    {
    }
}

class DicService {}

class DicArgument {}

class DicTagAttribute {}

class DicParameter {}

class DicExcludedService {} // error: Unused class DeadClassProviders\DicExcludedService

class NotInDic {} // error: Unused class DeadClassProviders\NotInDic

#[AsCommand('app:dead-class-provider')]
class CommandWithoutMembers
{
}

/**
 * @api
 */
class ApiClass
{
}

/**
 * @api
 */
interface ApiInterface
{
    public function method(): void;
}

final class RegisteredExtension implements \PHPUnit\Runner\Extension\Extension
{
    public function bootstrap(
        \PHPUnit\TextUI\Configuration\Configuration $configuration,
        \PHPUnit\Runner\Extension\Facade $facade,
        \PHPUnit\Runner\Extension\ParameterCollection $parameters,
    ): void
    {
        new UsedByExtension();
    }
}

class UsedByExtension {}
