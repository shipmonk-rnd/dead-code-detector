<?php declare(strict_types = 1);

namespace DeadClassTestsExcluder;

class UsedOnlyInTests // error: Unused class DeadClassTestsExcluder\UsedOnlyInTests (all usages excluded by tests excluder)
{
    public function method(): void // error: Unused DeadClassTestsExcluder\UsedOnlyInTests::method (all usages excluded by tests excluder)
    {
    }
}

class UsedOnlyByTypeInTests {} // error: Unused class DeadClassTestsExcluder\UsedOnlyByTypeInTests (all usages excluded by tests excluder)

class UsedInBoth
{
    public function method(): void
    {
    }
}

function testSrc(): void
{
    (new UsedInBoth())->method();
}
