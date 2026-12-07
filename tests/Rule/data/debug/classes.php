<?php declare(strict_types = 1);

namespace DebugClasses;

use Exception;

interface Event
{
    public function getName(): string;
}

class UsedEvent implements Event
{
    public function getName(): string
    {
        return 'used';
    }
}

class NeverCreatedEvent implements Event // error: Unused class DebugClasses\NeverCreatedEvent
{
    public function getName(): string // error: Unused DebugClasses\NeverCreatedEvent::getName
    {
        return 'dead';
    }
}

class NeverThrown extends Exception // error: Unused class DebugClasses\NeverThrown
{
    public function __construct() // error: Unused DebugClasses\NeverThrown::__construct
    {
        parent::__construct('never');
    }
}

class Dispatcher
{
    public function dispatch(Event $event): void
    {
        echo $event->getName();
    }
}

class UsedOnlyByDeadMethod {} // error: Unused class DebugClasses\UsedOnlyByDeadMethod

class Factory
{
    public function create(): UsedEvent
    {
        return new UsedEvent();
    }

    public function dead(): void // error: Unused DebugClasses\Factory::dead
    {
        new UsedOnlyByDeadMethod();
    }
}

function test(): void
{
    $factory = new Factory();
    (new Dispatcher())->dispatch($factory->create());
}
