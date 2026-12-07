<?php declare(strict_types = 1);

namespace RemovingClasses\Partial;

use Exception;

final class Alive
{

    public function used(): void
    {
    }

}

function test(): void
{
    (new Alive())->used();
}
