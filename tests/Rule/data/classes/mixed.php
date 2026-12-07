<?php declare(strict_types = 1);

namespace DeadClassMixed;

class NeverCreated // error: Unused class DeadClassMixed\NeverCreated
{
    public function shared(): void // error: Unused DeadClassMixed\NeverCreated::shared
    {
    }
}

class Created
{
    public function shared(): void
    {
    }
}

function test($mixed): void
{
    $mixed->shared();
    new Created();
}
