<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Compatibility;

use LogicException;
use PHPStan\Command\Output;
use PHPStan\Diagnose\DiagnoseExtension;
use function array_map;
use function count;
use function implode;
use function var_export;

final class BackwardCompatibilityChecker implements DiagnoseExtension
{

    /**
     * @param list<object> $servicesWithOldTag
     */
    public function __construct(
        private readonly array $servicesWithOldTag,
        private readonly ?bool $trackMixedAccessParameterValue,
        private readonly ?bool $offloadCollectorDataParameterValue,
    )
    {
    }

    public function check(): void
    {
        if (count($this->servicesWithOldTag) > 0) {
            $serviceClassNames = implode(' and ', array_map(static fn (object $service) => $service::class, $this->servicesWithOldTag));
            $plural = count($this->servicesWithOldTag) > 1 ? 's' : '';
            $isAre = count($this->servicesWithOldTag) > 1 ? 'are' : 'is';

            throw new LogicException("Service$plural $serviceClassNames $isAre registered with old tag 'shipmonk.deadCode.entrypointProvider'. Please update the tag to 'shipmonk.deadCode.memberUsageProvider'.");
        }

        if ($this->trackMixedAccessParameterValue !== null) {
            $newValue = var_export(!$this->trackMixedAccessParameterValue, return: true);
            throw new LogicException("Using deprecated parameter 'trackMixedAccess', please use 'parameters.shipmonkDeadCode.usageExcluders.usageOverMixed.enabled: $newValue' instead.");
        }
    }

    /**
     * PHPStan calls this with -vvv, and writes it to stderr, so it does not break machine-readable output
     */
    public function print(Output $output): void
    {
        if ($this->offloadCollectorDataParameterValue === null) {
            return;
        }

        $output->writeLineFormatted('');
        $output->writeLineFormatted("<fg=yellow>Parameter 'shipmonkDeadCode.cache.offloadCollectorData' is deprecated and has no effect. Remove it from your configuration.</>");
    }

}
