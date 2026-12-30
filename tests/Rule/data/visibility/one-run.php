<?php declare(strict_types = 1);

namespace VisibilityOneRun;

class GrandParent {
    public function hook(): int { // error: Method VisibilityOneRun\GrandParent::hook has useless public visibility (can be protected)
        return 1;
    }

    public function run(): int { // no error - used externally
        return $this->hook();
    }
}

class Middle extends GrandParent {
    public function hook(): int { // error: Method VisibilityOneRun\Middle::hook has useless public visibility (can be protected)
        return 2;
    }
}

class Child extends Middle {
    public function hook(): int { // error: Method VisibilityOneRun\Child::hook has useless public visibility (can be protected)
        return 3;
    }
}

class ExternalChild extends Middle {
    public function hook(): int { // no error - used externally, a child can be wider than its parent
        return 4;
    }
}

trait ConfigTrait {
    public static function config(): int { // error: Method VisibilityOneRun\ConfigTrait::config has useless public visibility (can be protected)
        return 1;
    }
}

class TestCase {
    use ConfigTrait;

    public function boot(): int { // no error - used externally
        return static::config();
    }
}

class ConcreteTest extends TestCase {
    public static function config(): int { // error: Method VisibilityOneRun\ConcreteTest::config has useless public visibility (can be protected)
        return 2;
    }
}

class Base {
    public const LIMIT = 1; // error: Constant VisibilityOneRun\Base::LIMIT has useless public visibility (can be protected)
    public int $value = 1; // error: Property VisibilityOneRun\Base::$value has useless public visibility (can be protected)

    public function read(): int { // no error - used externally
        return static::LIMIT + $this->value;
    }
}

class Derived extends Base {
    public const LIMIT = 2; // error: Constant VisibilityOneRun\Derived::LIMIT has useless public visibility (can be protected)
    public int $value = 2; // error: Property VisibilityOneRun\Derived::$value has useless public visibility (can be protected)
}

class CaseParent {
    public function Mixed(): int { // error: Method VisibilityOneRun\CaseParent::Mixed has useless public visibility (can be protected)
        return 1;
    }

    public function run(): int { // no error - used externally
        return $this->mixed();
    }
}

class CaseChild extends CaseParent {
    public function mixed(): int { // error: Method VisibilityOneRun\CaseChild::mixed has useless public visibility (can be protected)
        return 2;
    }
}

trait TwiceTrait {
    public function twice(): int { // no error - the class and its ancestor use the trait, the member is its own floor then (kept as declared)
        return 1;
    }
}

class TwiceParent {
    use TwiceTrait;

    public function run(): int { // no error - used externally
        return $this->twice();
    }
}

class TwiceChild extends TwiceParent {
    use TwiceTrait;
}

class DeadParent {
    public function hook(): int { // no error - no usage, it keeps its visibility and stays the floor of the child
        return 1;
    }
}

class DeadChild extends DeadParent {
    public function hook(): int { // no error - the parent stays public
        return $this->helper();
    }

    public function helper(): int { // error: Method VisibilityOneRun\DeadChild::helper has useless public visibility (can be private)
        return 2;
    }

    public function run(): int { // no error - used externally
        return $this->hook();
    }
}

function test(): void {
    (new Child())->run();
    (new ExternalChild())->hook();
    (new ConcreteTest())->boot();
    (new Derived())->read();
    (new CaseChild())->run();
    (new TwiceChild())->run();
    (new DeadChild())->run();
}
