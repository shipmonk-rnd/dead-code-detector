<?php declare(strict_types = 1);

namespace VisibilityExcluded;

class Service {
    public function run(): int { // no error - used externally
        return $this->testedHelper() + $this->helper();
    }

    public function testedHelper(): int { // no error - a test calls it, the tests excluder must not hide that usage
        return 1;
    }

    public function helper(): int { // error: Method VisibilityExcluded\Service::helper() is used only in its class, it can be private
        return 2;
    }
}

function test(): void {
    (new Service())->run();
    \VisibilityExcludedTests\test();
}
