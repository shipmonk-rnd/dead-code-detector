<?php declare(strict_types = 1);

namespace VisibilityTraitOtherHolder;

trait AssertTrait {
    public function assertOnOtherHolder(): int { // no error - TestCase calls it on Browser, both use the trait
        return $this->selfOnly();
    }

    public function selfOnly(): int { // error: Method VisibilityTraitOtherHolder\AssertTrait::selfOnly() is used only in classes that use the trait, it can be private
        return 1;
    }

    public function calledByChildOfHolder(): int { // error: Method VisibilityTraitOtherHolder\AssertTrait::calledByChildOfHolder() is used only in the hierarchy of classes that use the trait, it can be protected
        return 2;
    }

    public static int $counter = 0; // error: Property VisibilityTraitOtherHolder\AssertTrait::$counter is used only in the hierarchy of classes that use the trait, it can be protected
}

class Browser {
    use AssertTrait;
}

class TestCase {
    use AssertTrait;

    public function run(Browser $browser): int { // no error - used externally
        return $browser->assertOnOtherHolder();
    }
}

class ChildTestCase extends TestCase {
    public function runChild(): int { // no error - used externally
        self::$counter++;
        return $this->calledByChildOfHolder();
    }
}

function test(): void {
    (new TestCase())->run(new Browser());
    (new ChildTestCase())->runChild();
}
