<?php declare(strict_types = 1);

namespace DebugPropertyCopy;

class Source
{

    public function __construct(
        public int $toRead,
        public int $toNeverRead, // error: Property DebugPropertyCopy\Source::$toNeverRead is never read
    )
    {
    }

    public function copy(): Target
    {
        return new Target($this->toRead, $this->toNeverRead);
    }

}

class Target
{

    public function __construct(
        public int $read,
        public int $neverRead, // error: Property DebugPropertyCopy\Target::$neverRead is never read
    )
    {
    }

}

echo (new Source(1, 2))->copy()->read;
