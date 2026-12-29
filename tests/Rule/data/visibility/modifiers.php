<?php declare(strict_types = 1);

namespace VisibilityModifiers;

class Modifiers {
    final public const FINAL_CONST = 1; // error: Constant VisibilityModifiers\Modifiers::FINAL_CONST has useless public visibility (can be private)

    const NO_MODIFIER = 2; // error: Constant VisibilityModifiers\Modifiers::NO_MODIFIER has useless public visibility (can be private)

    public const GROUP_A = 3, GROUP_B = 4; // error: Constant VisibilityModifiers\Modifiers::GROUP_A has useless public visibility (can be private)

    public function __construct(
        readonly int $promoted = 0, // error: Property VisibilityModifiers\Modifiers::$promoted has useless public visibility (can be private)
    ) {}

    public function run(): int { // no error - used externally
        return self::FINAL_CONST + self::NO_MODIFIER + self::GROUP_A + self::GROUP_B + $this->promoted + $this->finalMethod() + $this->noModifier();
    }

    final public function finalMethod(): int { // error: Method VisibilityModifiers\Modifiers::finalMethod has useless public visibility (can be private)
        return 1;
    }

    function noModifier(): int { // error: Method VisibilityModifiers\Modifiers::noModifier has useless public visibility (can be private)
        return 1;
    }
}

function test(): void {
    (new Modifiers())->run();
    echo Modifiers::GROUP_B;
}
