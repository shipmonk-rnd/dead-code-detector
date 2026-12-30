<?php declare(strict_types = 1);

namespace GroupingPropertyCopy;

class CycleA {

    public function __construct(
        public int $a,
    ) {}

    public function toB(): CycleB {
        return new CycleB($this->a);
    }

}

class CycleB {

    public function __construct(
        public int $b,
    ) {}

    public function toA(): CycleA {
        return new CycleA($this->b);
    }

}

class Source {
    public function __construct(public int $copied) {}
}

class Target {

    public function __construct(
        public int $neverRead,
    ) {}

}

class ReadTarget {
    public function __construct(public int $read) {}
}

class DeadCaller {

    public function __construct(private int $value) {
    }

    // the target property is read, but nobody calls this method
    public function copy(): ReadTarget {
        return new ReadTarget($this->value);
    }

}

function test(Source $source, DeadCaller $deadCaller): void {
    (new CycleA(1))->toB()->toA();
    new Target($source->copied);
    echo (new ReadTarget(1))->read;
    new Source(1);
    new DeadCaller(1);
}
