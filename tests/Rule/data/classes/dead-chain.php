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
