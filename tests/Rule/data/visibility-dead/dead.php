<?php declare(strict_types = 1);

namespace VisibilityDead;

class Service {
    public function entry(): int { // no error - used externally
        return $this->alive();
    }

    public function alive(): int { // error: Method VisibilityDead\Service::alive has useless public visibility (can be private)
        return 1;
    }

    public function deadRoot(): int { // error: Unused VisibilityDead\Service::deadRoot
        return $this->transitivelyDead();
    }

    public function transitivelyDead(): int { // no visibility error - it is in the tip of the dead method above
        return 2;
    }
}

function test(): void {
    (new Service())->entry();
}
