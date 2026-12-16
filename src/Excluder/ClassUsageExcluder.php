<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Excluder;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use ShipMonk\PHPStan\DeadCode\Graph\ClassUsage;

/**
 * Optional extension of MemberUsageExcluder that can also exclude usages of classes themselves (type hints, instanceof, X::class, ...).
 * A plain MemberUsageExcluder never receives those.
 *
 * Register it with the same tag as MemberUsageExcluder.
 */
interface ClassUsageExcluder extends MemberUsageExcluder
{

    public function shouldExcludeClassUsage(
        ClassUsage $usage,
        Node $node,
        Scope $scope,
    ): bool;

}
