<?php declare(strict_types = 1);

namespace VisibilityTraitAdaptations;

trait T {
    public function narrowed(): int { // no error - a use statement sets its visibility ("narrowed as protected")
        return 1;
    }

    public function renamed(): int { // no error - a use statement gives it another name
        return 2;
    }

    public function conflict(): int { // error: Method VisibilityTraitAdaptations\T::conflict() is used only in classes that use the trait, it can be private
        return 3;
    }

    public function plain(): int { // error: Method VisibilityTraitAdaptations\T::plain() is used only in classes that use the trait, it can be private
        return 4;
    }

    public function qualified(): int { // no error - another class sets its visibility ("T::qualified as private")
        return 6;
    }
}

trait U {
    public function conflict(): int { // no error - no usage, T::conflict replaces it
        return 5;
    }
}

class Host {
    use T, U {
        narrowed as protected;
        renamed as public other;
        T::conflict insteadof U;
    }

    public function run(): int { // no error - used externally
        return $this->narrowed() + $this->renamed() + $this->conflict() + $this->plain();
    }
}

class OtherHost {
    use T {
        T::qualified as private;
    }

    public function run(): int { // no error - used externally
        return $this->qualified();
    }
}

function test(): void {
    $host = new Host();
    $host->run();
    $host->other();
    (new OtherHost())->run();
}
