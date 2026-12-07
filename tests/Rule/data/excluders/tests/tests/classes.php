<?php declare(strict_types = 1);

namespace DeadClassTestsExcluder;

class DeclaredInTests
{
    public function method(?UsedOnlyByTypeInTests $param): void
    {
    }
}

function testTests(): void
{
    (new UsedOnlyInTests())->method();
    (new UsedInBoth())->method();
    (new DeclaredInTests())->method(null);
}
