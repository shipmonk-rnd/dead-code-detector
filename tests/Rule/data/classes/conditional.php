<?php declare(strict_types = 1);

namespace DeadClassConditional;

use ArrayIterator;
use Exception;
use IteratorAggregate;
use Traversable;

class NeverThrownException extends Exception {} // error: Unused class DeadClassConditional\NeverThrownException

class NeverThrownExceptionWithConstructor extends Exception // error: Unused class DeadClassConditional\NeverThrownExceptionWithConstructor
{
    public function __construct(string $message) // error: Unused DeadClassConditional\NeverThrownExceptionWithConstructor::__construct
    {
        parent::__construct($message . OnlyUsedByDeadConstructor::SUFFIX);
    }
}

class OnlyUsedByDeadConstructor // error: Unused class DeadClassConditional\OnlyUsedByDeadConstructor
{
    public const SUFFIX = '!'; // error: Unused DeadClassConditional\OnlyUsedByDeadConstructor::SUFFIX
}

class ThrownException extends Exception
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}

/**
 * @implements IteratorAggregate<int, int>
 */
class NeverUsedIterator implements IteratorAggregate // error: Unused class DeadClassConditional\NeverUsedIterator
{
    public function getIterator(): Traversable // error: Unused DeadClassConditional\NeverUsedIterator::getIterator
    {
        return new ArrayIterator([]);
    }
}

/**
 * @implements IteratorAggregate<int, int>
 */
class UsedIterator implements IteratorAggregate
{
    public function getIterator(): Traversable
    {
        return new ArrayIterator([]);
    }
}

function test(): void
{
    foreach (new UsedIterator() as $item) {
        echo $item;
    }

    throw new ThrownException('message');
}
