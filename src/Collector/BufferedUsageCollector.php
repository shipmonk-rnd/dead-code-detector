<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Collector;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\ClassMethodsNode;
use ShipMonk\PHPStan\DeadCode\Graph\CollectedUsage;
use function array_map;

/**
 * @phpstan-require-implements Collector
 */
trait BufferedUsageCollector
{

    /**
     * @var list<CollectedUsage>
     */
    private array $usages = [];

    /**
     * @return non-empty-list<string>|null
     */
    private function tryFlushBuffer(
        Node $node,
        Scope $scope,
    ): ?array
    {
        if ($this->usages !== [] && (!$scope->isInClass() || $node instanceof ClassMethodsNode)) { // @phpstan-ignore phpstanApi.instanceofAssumption
            $scopeFile = $scope->getFile();
            $serializedUsages = array_map(
                static fn (CollectedUsage $usage): string => $usage->serialize($scopeFile),
                $this->usages,
            );
            $this->usages = [];

            return $serializedUsages;
        }

        return null;
    }

}
