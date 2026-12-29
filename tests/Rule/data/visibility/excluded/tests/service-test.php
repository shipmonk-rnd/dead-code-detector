<?php declare(strict_types = 1);

namespace VisibilityExcludedTests;

use VisibilityExcluded\Service;

function test(): void {
    (new Service())->testedHelper();
}
