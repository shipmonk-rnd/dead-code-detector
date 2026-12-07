<?php declare(strict_types = 1);

namespace DeadClassChain;

class UsedOnlyByDeadMethod // error: Unused class DeadClassChain\UsedOnlyByDeadMethod
{
    public function call(): void // error: Unused DeadClassChain\UsedOnlyByDeadMethod::call
    {
        UsedOnlyByDeadClass::call();
    }
}

class UsedOnlyByDeadClass // error: Unused class DeadClassChain\UsedOnlyByDeadClass
{
    public static function call(): void // error: Unused DeadClassChain\UsedOnlyByDeadClass::call
    {
    }
}

class UsedOnlyByTypeOfDeadClass {} // error: Unused class DeadClassChain\UsedOnlyByTypeOfDeadClass

class UsedByTypeOfAliveClass {}

class DeadWithTypedProperty // error: Unused class DeadClassChain\DeadWithTypedProperty
{
    public ?UsedOnlyByTypeOfDeadClass $property = null; // error: Property DeadClassChain\DeadWithTypedProperty::$property is never read
}

class First // error: Unused class DeadClassChain\First
{
    public function __construct(?Second $second) // error: Unused DeadClassChain\First::__construct
    {
    }
}

class Second // error: Unused class DeadClassChain\Second
{
    public function __construct(?First $first) // error: Unused DeadClassChain\Second::__construct
    {
    }
}

class Alive
{

    public ?UsedByTypeOfAliveClass $property = null;

    public function dead(): void // error: Unused DeadClassChain\Alive::dead
    {
        (new UsedOnlyByDeadMethod())->call();
    }

}

function test(): void
{
    $alive = new Alive();
    echo $alive->property === null ? 1 : 0;
}

class UsedOnlyByMagicMethodOfDeadClass // error: Unused class DeadClassChain\UsedOnlyByMagicMethodOfDeadClass
{
    public static function call(): void // error: Unused DeadClassChain\UsedOnlyByMagicMethodOfDeadClass::call
    {
    }
}

class UsedOnlyByConstantOfDeadClass // error: Unused class DeadClassChain\UsedOnlyByConstantOfDeadClass
{
    public const VALUE = 1; // error: Unused DeadClassChain\UsedOnlyByConstantOfDeadClass::VALUE
}

class DeadInvokable // error: Unused class DeadClassChain\DeadInvokable
{
    public const VALUE = UsedOnlyByConstantOfDeadClass::VALUE; // error: Unused DeadClassChain\DeadInvokable::VALUE

    public function __invoke(): void
    {
        UsedOnlyByMagicMethodOfDeadClass::call();
    }
}

class UsedByMagicMethodOfAliveClass
{
    public static function call(): void
    {
    }
}

class UsedByConstantOfAliveClass
{
    public const VALUE = 1;
}

class AliveInvokable
{
    public const VALUE = UsedByConstantOfAliveClass::VALUE;

    public function __invoke(): void
    {
        UsedByMagicMethodOfAliveClass::call();
    }
}

function testInvokable(): void
{
    echo AliveInvokable::VALUE;
}

class UsedOnlyByDeadClassWithSelfUsage // error: Unused class DeadClassChain\UsedOnlyByDeadClassWithSelfUsage
{
    public const VALUE = 1; // error: Unused DeadClassChain\UsedOnlyByDeadClassWithSelfUsage::VALUE

    public static function self(): int // error: Unused DeadClassChain\UsedOnlyByDeadClassWithSelfUsage::self
    {
        return self::VALUE;
    }
}

class DeadWithSelfUsage // error: Unused class DeadClassChain\DeadWithSelfUsage
{
    public const VALUE = 1; // error: Unused DeadClassChain\DeadWithSelfUsage::VALUE

    public static function self(): int // error: Unused DeadClassChain\DeadWithSelfUsage::self
    {
        return self::VALUE + UsedOnlyByDeadClassWithSelfUsage::self();
    }
}
