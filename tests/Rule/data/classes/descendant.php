<?php declare(strict_types = 1);

namespace DeadClassDescendant;

abstract class Event
{
    abstract public static function getName(): string;

    abstract public function describe(): string;
}

class UsedEvent extends Event
{
    public static function getName(): string
    {
        return 'used';
    }

    public function describe(): string
    {
        return UsedDescriber::describe();
    }
}

class NeverCreatedEvent extends Event // error: Unused class DeadClassDescendant\NeverCreatedEvent
{
    public static function getName(): string // error: Unused DeadClassDescendant\NeverCreatedEvent::getName
    {
        return 'dead';
    }

    public function describe(): string // error: Unused DeadClassDescendant\NeverCreatedEvent::describe
    {
        return DeadDescriber::describe();
    }
}

class UsedDescriber
{
    public static function describe(): string
    {
        return 'used';
    }
}

class DeadDescriber // error: Unused class DeadClassDescendant\DeadDescriber
{
    public static function describe(): string // error: Unused DeadClassDescendant\DeadDescriber::describe
    {
        return 'dead';
    }
}

class Dispatcher
{
    public function dispatch(Event $event): void
    {
        echo $event::getName();
        echo $event->describe();
    }
}

class OtherDispatcher
{
    public function dispatch(Event $event): void
    {
        echo $event::getName();
    }
}

class NeverCreatedDispatcher // error: Unused class DeadClassDescendant\NeverCreatedDispatcher
{
    public function dispatch(Event $event): void // error: Unused DeadClassDescendant\NeverCreatedDispatcher::dispatch
    {
        echo $event->describe();
    }
}

function dispatch(Event $event): void
{
    echo $event::getName();
}

(new Dispatcher())->dispatch(new UsedEvent());
(new OtherDispatcher())->dispatch(new UsedEvent());
dispatch(new UsedEvent());
