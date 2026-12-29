<?php declare(strict_types = 1);

namespace VisibilityLateStaticBinding;

class Monitor {
    protected const LIMIT = 1; // no error - a descendant does not inherit a private constant, static::LIMIT fails there
    protected const SELF_LIMIT = 2; // error: Constant VisibilityLateStaticBinding\Monitor::SELF_LIMIT has useless protected visibility (can be private)
    protected static int $counter = 0; // error: Property VisibilityLateStaticBinding\Monitor::$counter has useless protected visibility (can be private)

    public function run(): int { // no error - used externally
        return static::LIMIT + self::SELF_LIMIT + static::$counter + static::helper() + $this->instanceHelper();
    }

    protected static function helper(): int { // error: Method VisibilityLateStaticBinding\Monitor::helper has useless protected visibility (can be private)
        return 1;
    }

    protected function instanceHelper(): int { // error: Method VisibilityLateStaticBinding\Monitor::instanceHelper has useless protected visibility (can be private)
        return 1;
    }
}

class InotifyMonitor extends Monitor {
}

final class FinalMonitor {
    public const LIMIT = 1; // error: Constant VisibilityLateStaticBinding\FinalMonitor::LIMIT has useless public visibility (can be private)

    public function run(): int { // no error - used externally
        return static::LIMIT;
    }
}

function test(): void {
    (new InotifyMonitor())->run();
    (new FinalMonitor())->run();
}
