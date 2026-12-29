<?php declare(strict_types = 1);

namespace VisibilityLateStaticBinding;

class Monitor {
    protected const LIMIT = 1; // no error - a descendant does not inherit a private constant, static::LIMIT fails there
    protected const SELF_LIMIT = 2; // error: Constant VisibilityLateStaticBinding\Monitor::SELF_LIMIT has useless protected visibility (can be private)
    protected static int $counter = 0; // no error - static:: access in a class that is not final
    protected static int $selfCounter = 0; // error: Property VisibilityLateStaticBinding\Monitor::$selfCounter has useless protected visibility (can be private)

    public function run(): int { // no error - used externally
        return static::LIMIT + self::SELF_LIMIT + static::$counter + self::$selfCounter + static::helper() + self::selfHelper() + $this->instanceHelper();
    }

    protected static function helper(): int { // no error - static:: call in a class that is not final
        return 1;
    }

    protected static function selfHelper(): int { // error: Method VisibilityLateStaticBinding\Monitor::selfHelper has useless protected visibility (can be private)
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
        return static::LIMIT + static::helper();
    }

    public static function helper(): int { // error: Method VisibilityLateStaticBinding\FinalMonitor::helper has useless public visibility (can be private)
        return 1;
    }
}

trait PairTrait {
    public function pair(): int { // no error - used externally
        return static::mapping();
    }
}

class PairEnum {
    use PairTrait;

    protected static function mapping(): int { // no error - the trait calls it through static::
        return 1;
    }
}

trait AbstractPairTrait {
    abstract protected static function mapping(): int;

    public function pair(): int { // no error - used externally
        return static::mapping();
    }
}

final class FinalPairEnum {
    use AbstractPairTrait;

    protected static function mapping(): int { // no error - the trait declares it as abstract protected
        return 1;
    }
}

function test(): void {
    (new InotifyMonitor())->run();
    (new FinalMonitor())->run();
    (new PairEnum())->pair();
    (new FinalPairEnum())->pair();
}
