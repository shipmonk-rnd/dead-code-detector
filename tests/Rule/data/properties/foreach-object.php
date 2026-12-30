<?php declare(strict_types = 1);

namespace ForeachObject;

use ArrayIterator;
use IteratorAggregate;
use Traversable;

final class IteratedFromOutside
{
    public string $first = 'a';
    public string $second = 'b';
}

final class IteratedFromInside
{
    public string $pub = 'a';
    private string $priv = 'b';

    public function dump(): void
    {
        foreach ($this as $name => $value) {
            echo $name;
        }
    }
}

class IteratedParent
{
    public string $parentProp = 'a';
}

class IteratedChild extends IteratedParent
{
    public string $childProp = 'b';
}

final class IteratedInUnion
{
    public string $prop = 'a';
}

final class IteratedNullable
{
    public string $prop = 'a';
}

final class IteratedByReference
{
    public string $prop;
}

final class IteratedByValue
{
    public string $prop; // error: Property ForeachObject\IteratedByValue::$prop is never written
}

/**
 * @implements IteratorAggregate<int, int>
 */
final class IteratedTraversable implements IteratorAggregate
{
    public string $prop = 'a'; // error: Property ForeachObject\IteratedTraversable::$prop is never read

    public function getIterator(): Traversable
    {
        return new ArrayIterator([1]);
    }
}

final class NeverIterated
{
    public string $prop = 'a'; // error: Property ForeachObject\NeverIterated::$prop is never read
}

/**
 * @param array<int>|IteratedInUnion|IteratedTraversable $union
 */
function iterateTyped(
    IteratedParent $parent,
    array|IteratedInUnion|IteratedTraversable $union,
    ?IteratedNullable $nullable,
): void
{
    foreach ($parent as $value) {
        echo $value;
    }

    foreach ($union as $value) {
        echo $value;
    }

    foreach ($nullable as $value) {
        echo $value;
    }
}

function iterateUnknown(mixed $mixed, object $object): void
{
    // unknown type must not mark every property in the codebase
    foreach ($mixed as $value) {
        echo $value;
    }

    foreach ($object as $value) {
        echo $value;
    }
}

function test(): void
{
    foreach (new IteratedFromOutside() as $value) {
        echo $value;
    }

    (new IteratedFromInside())->dump();

    foreach (new IteratedTraversable() as $value) {
        echo $value;
    }

    $byReference = new IteratedByReference();
    foreach ($byReference as &$reference) {
        $reference = 'x';
    }

    foreach (new IteratedByValue() as $value) {
        echo $value;
    }

    iterateTyped(new IteratedChild(), new IteratedInUnion(), new IteratedNullable());
    iterateUnknown([], new NeverIterated());
}
