<?php declare(strict_types = 1);

namespace DeadPropertyPromotedSelfCopy;

class Rate {

    public function __construct(
        public int $read,
        public int $copiedByPosition, // error: Property DeadPropertyPromotedSelfCopy\Rate::$copiedByPosition is never read
        protected int $copiedByName, // error: Property DeadPropertyPromotedSelfCopy\Rate::$copiedByName is never read
        private int $copiedByClassName, // error: Property DeadPropertyPromotedSelfCopy\Rate::$copiedByClassName is never read
        public ?int $copiedByNullsafe, // error: Property DeadPropertyPromotedSelfCopy\Rate::$copiedByNullsafe is never read
        public int $copiedAndRead,
        public int $copiedToOther,
        public int $other, // error: Property DeadPropertyPromotedSelfCopy\Rate::$other is never read
        public int $changed,
        public int $sameName, // error: Property DeadPropertyPromotedSelfCopy\Rate::$sameName is never read
        public int $copiedByStatic,
        public int $copiedAfterUnpacking = 0,
    ) {
    }

    public function withRead(int $read): self
    {
        return new self(
            $read,
            $this->copiedByPosition,
            copiedByName: $this->copiedByName,
            copiedByClassName: 4,
            copiedByNullsafe: 5,
            copiedAndRead: $this->copiedAndRead,
            copiedToOther: $this->copiedToOther,
            other: $this->copiedToOther,
            changed: $this->changed + 1,
            sameName: 10,
            copiedByStatic: 11,
        );
    }

    public static function copy(Rate $rate, ?Rate $nullable, Money $money): Rate
    {
        return new Rate(
            1,
            2,
            3,
            $rate->copiedByClassName,
            $nullable?->copiedByNullsafe,
            $rate->copiedAndRead,
            7,
            8,
            9,
            $money->sameName,
            11,
        );
    }

    /**
     * @param array{int, int, int, int, int, int, int, int, int, int, int} $values
     */
    public function withValues(array $values): self
    {
        return new self(...$values, copiedAfterUnpacking: $this->copiedAfterUnpacking);
    }

    public function withStatic(): static
    {
        return new static(1, 2, 3, 4, 5, 6, 7, 8, 9, 10, $this->copiedByStatic); // can call a constructor of a child
    }

}

class Money {

    public function __construct(
        public int $sameName,
        public int $usedInConstructor,
        public int $withSetHook {
            set (int $value) {
                $this->withSetHook = $value;
            }
        },
        public int $copiedOutside,
        public int $copiedInChild,
    ) {
        if ($usedInConstructor < 0) {
            throw new \LogicException();
        }
    }

    public function copy(): self
    {
        return new self(1, $this->usedInConstructor, $this->withSetHook, 4, 5);
    }

}

class Price extends Money {

    public function copyInChild(): self
    {
        return new self(1, 2, 3, 4, $this->copiedInChild); // not detected, the constructor is in the parent
    }

}

class Label {

    public function __construct(
        public string $copiedFromMixed,
        public string $copiedFromOtherType, // error: Property DeadPropertyPromotedSelfCopy\Label::$copiedFromOtherType is never read
        public string $copiedByDynamicName,
        public string &$copiedToReference,
    ) {
    }

    public function copy(mixed $mixed, \stdClass $other): self
    {
        return new self($mixed->copiedFromMixed, $other->copiedFromOtherType, $this->{'copiedByDynamicName'}, $this->copiedToReference);
    }

}

class Dimensions {

    public function __construct(
        public int $usedByCompact,
    ) {
        echo json_encode(compact('usedByCompact'));
    }

    public function copy(): self
    {
        return new self($this->usedByCompact);
    }

}

class Volume {

    public function __construct(
        public int $usedByDynamicVariable,
        string $name,
    ) {
        echo $$name;
    }

    public function copy(): self
    {
        return new self($this->usedByDynamicVariable, 'usedByDynamicVariable');
    }

}

class Template {

    public function __construct(
        public string $usedByInclude,
    ) {
        include __DIR__ . '/template.php';
    }

    public function copy(): self
    {
        return new self($this->usedByInclude);
    }

}

trait Copyable {

    public function __construct(
        public int $copiedInTrait, // error: Property DeadPropertyPromotedSelfCopy\Copyable::$copiedInTrait is never read
    ) {
    }

    public function copy(): self
    {
        return new self($this->copiedInTrait);
    }

}

class Weight {

    use Copyable;

}

function test(Rate $rate, Money $money, Price $price, Weight $weight, Label $label, Dimensions $dimensions, Volume $volume, Template $template): void
{
    echo $rate->withRead(1)->read;
    echo $rate->withValues([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11])->copiedAndRead;
    Rate::copy($rate, null, $money);
    $rate->withStatic();

    $money->copy();
    $price->copyInChild();
    new Money(1, 2, 3, $money->copiedOutside, 5); // not detected, the call is outside of the class
    $weight->copy();
    $label->copy($label, new \stdClass());
    $dimensions->copy();
    $volume->copy();
    $template->copy();

    $anonymous = new class (1) {

        public function __construct(
            public int $copiedInAnonymousClass,
        ) {
        }

        public function copy(): self
        {
            return new self($this->copiedInAnonymousClass);
        }

    };
    $anonymous->copy();
}
