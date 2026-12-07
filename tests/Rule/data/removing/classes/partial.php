<?php declare(strict_types = 1);

namespace RemovingClasses\Partial;

use Exception;

/**
 * Nothing refers to this class.
 */
final class Dead extends Exception
{

    public function __construct()
    {
        parent::__construct('dead');
    }

}

interface DeadInterface
{

    public function method(): void;

}

final class Alive
{

    public function used(): void
    {
    }

    public function unused(): void
    {
    }

}

function test(): void
{
    (new Alive())->used();
}
