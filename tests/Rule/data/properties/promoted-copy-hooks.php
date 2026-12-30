<?php declare(strict_types = 1);

namespace DeadPropertyPromotedCopyHooks;

class SetHook {

    public function __construct(
        public int $value {
            set (int $value) {
                echo $value;
                $this->value = $value;
            }
        },
    ) {}

    public function copy(): self
    {
        return new self($this->value);
    }

}

class ParentWithHook {

    public int $inherited = 0 { // error: Property DeadPropertyPromotedCopyHooks\ParentWithHook::$inherited is never read
        set (int $value) {
            echo $value;
            $this->inherited = $value;
        }
    }

}

class InheritedHook extends ParentWithHook {

    public function __construct(public int $inherited) {}

    public function copy(): self
    {
        return new self($this->inherited);
    }

}

class GetHook {

    public int $source {
        get => $this->calledByHook();
    }

    private function calledByHook(): int
    {
        return 1;
    }

    public function copy(): Target
    {
        return new Target($this->source);
    }

}

class Target {
    public function __construct(
        public int $neverRead, // error: Property DeadPropertyPromotedCopyHooks\Target::$neverRead is never read
    ) {}
}

function test(): void
{
    (new SetHook(1))->copy();
    (new InheritedHook(1))->copy();
    (new GetHook())->copy();
}
