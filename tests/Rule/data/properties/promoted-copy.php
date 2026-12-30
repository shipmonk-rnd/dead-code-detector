<?php declare(strict_types = 1);

namespace DeadPropertyPromotedCopy;

class Rate {

    public function __construct(
        public int $read,
        public int $byPosition, // error: Property DeadPropertyPromotedCopy\Rate::$byPosition is never read
        protected int $byName, // error: Property DeadPropertyPromotedCopy\Rate::$byName is never read
        private int $byClassName, // error: Property DeadPropertyPromotedCopy\Rate::$byClassName is never read
        public ?int $byNullsafe, // error: Property DeadPropertyPromotedCopy\Rate::$byNullsafe is never read
        public int $copiedAndRead,
        public int $copiedToRead,
        public int $copiedToDead, // error: Property DeadPropertyPromotedCopy\Rate::$copiedToDead is never read
        public int $changed,
        public int $byStatic,
        public int $afterUnpacking = 0, // error: Property DeadPropertyPromotedCopy\Rate::$afterUnpacking is never read
    ) {
    }

    public function withRead(int $read): self
    {
        return new self(
            $read,
            $this->byPosition,
            byName: $this->byName,
            byClassName: 1,
            byNullsafe: 1,
            copiedAndRead: $this->copiedToRead,
            copiedToRead: 1,
            copiedToDead: 1,
            changed: $this->changed + 1,
            byStatic: 1,
        );
    }

    public static function copy(Rate $rate, ?Rate $nullable): Rate
    {
        return new Rate(1, $rate->copiedToDead, 1, $rate->byClassName, $nullable?->byNullsafe, $rate->copiedAndRead, 1, 1, 1, 1);
    }

    /**
     * @param array{int, int, int, int, int, int, int, int, int, int} $values
     */
    public function withValues(array $values): self
    {
        return new self(...$values, afterUnpacking: $this->afterUnpacking);
    }

    public function withStatic(): static
    {
        return new static(1, 1, 1, 1, 1, 1, 1, 1, 1, $this->byStatic); // can call a constructor of a child
    }

}

class ChainA { // the last property of the chain is read
    public function __construct(public int $a) {}
}

class ChainB {
    public function __construct(public int $b) {}
}

class ChainC {
    public function __construct(public int $c) {}
}

class UsedInConstructor {

    public int $count;

    public function __construct(
        public array $items,
        public array $unused, // error: Property DeadPropertyPromotedCopy\UsedInConstructor::$unused is never read
    ) {
        $this->count = count($items);
    }

    public function copy(): self
    {
        return new self($this->items, $this->unused);
    }

}

class UsedByCompact {

    public function __construct(public int $value) {
        echo json_encode(COMPACT('value'));
    }

    public function copy(): self
    {
        return new self($this->value);
    }

}

class UsedByDynamicVariable {

    public function __construct(public int $value, string $name) {
        echo $$name;
    }

    public function copy(): self
    {
        return new self($this->value, 'value');
    }

}

class UsedByInclude {

    public function __construct(public int $value) {
        include __DIR__ . '/template.php';
    }

    public function copy(): self
    {
        return new self($this->value);
    }

}

class UsedByEval {

    public function __construct(public int $value) {
        eval('echo $value;');
    }

    public function copy(): self
    {
        return new self($this->value);
    }

}

class UsedByFuncGetArgs {

    public function __construct(public int $value) {
        echo json_encode(func_get_args());
    }

    public function copy(): self
    {
        return new self($this->value);
    }

}

class ByReference {

    public function __construct(public int &$value) {}

    public function copy(): self
    {
        return new self($this->value);
    }

}

class NotPromoted {

    public function __construct(int $value) {}

}

class CopiedToNotPromoted {

    public function __construct(public int $value) {}

    public function copy(): NotPromoted
    {
        return new NotPromoted($this->value);
    }

}

class CopiedToVendor {

    public function __construct(public string $value) {}

    public function copy(): \LogicException
    {
        return new \LogicException($this->value);
    }

}

class CopiedFromMixed {

    public function __construct(public int $fromMixed) {}

    public function copy(mixed $mixed): self
    {
        return new self($mixed->fromMixed);
    }

}

trait Copyable {

    public function __construct(
        public int $inTrait, // error: Property DeadPropertyPromotedCopy\Copyable::$inTrait is never read
    ) {}

    public function copy(): self
    {
        return new self($this->inTrait);
    }

}

class UsesTraitConstructor {
    use Copyable;
}

trait Swappable {

    public function __construct( // error: Unused DeadPropertyPromotedCopy\Swappable::__construct
        public int $first, // error: Property DeadPropertyPromotedCopy\Swappable::$first is never read // error: Property DeadPropertyPromotedCopy\Swappable::$first is never written
        public int $second, // error: Property DeadPropertyPromotedCopy\Swappable::$second is never read // error: Property DeadPropertyPromotedCopy\Swappable::$second is never written
    ) {}

    public function copy(): self
    {
        return new self($this->first, $this->second);
    }

}

class OverridesTraitConstructor { // the copy swaps the values

    use Swappable;

    public function __construct(
        public int $second,
        public int $first,
    ) {}

}

class ParentClass {
    public function __construct(
        public int $inherited, // error: Property DeadPropertyPromotedCopy\ParentClass::$inherited is never read
        public int $redeclared, // error: Property DeadPropertyPromotedCopy\ParentClass::$redeclared is never read
    ) {}
}

class ChildClass extends ParentClass {

    public int $redeclared; // error: Property DeadPropertyPromotedCopy\ChildClass::$redeclared is never written

    public function copy(CopySource $source): self
    {
        return new self($this->inherited, $source->toRedeclared);
    }

}

class CopySource {
    public function __construct(public int $toRedeclared) {}
}

function test(
    Rate $rate,
    ChainA $chainA,
    ChainB $chainB,
    UsedInConstructor $usedInConstructor,
    ChildClass $child,
): void
{
    echo $rate->withRead(1)->read;
    echo $rate->withValues([1, 1, 1, 1, 1, 1, 1, 1, 1, 1])->copiedAndRead;
    Rate::copy($rate, null);
    $rate->withStatic();

    new ChainA(1);
    new ChainB($chainA->a);
    echo (new ChainC($chainB->b))->c;

    echo $usedInConstructor->copy()->count;
    (new UsedInConstructor([], []))->copy();
    (new UsedByCompact(1))->copy();
    (new UsedByDynamicVariable(1, 'value'))->copy();
    (new UsedByInclude(1))->copy();
    (new UsedByEval(1))->copy();
    (new UsedByFuncGetArgs(1))->copy();
    $value = 1;
    (new ByReference($value))->copy();
    (new CopiedToNotPromoted(1))->copy();
    (new CopiedToVendor(''))->copy();
    (new CopiedFromMixed(1))->copy($rate);
    (new UsesTraitConstructor(1))->copy();
    echo (new OverridesTraitConstructor(1, 2))->copy()->second;
    echo $child->copy(new CopySource(1))->redeclared;

    $anonymous = new class (1) {

        public function __construct(public int $inAnonymousClass) {}

        public function copy(): self
        {
            return new self($this->inAnonymousClass);
        }

    };
    $anonymous->copy();
}
