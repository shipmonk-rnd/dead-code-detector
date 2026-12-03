<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Formatter;

use LogicException;
use PHPStan\Command\AnalysisResult;
use PHPStan\Command\ErrorFormatter\ErrorFormatter;
use PHPStan\Command\Output;
use PHPStan\DependencyInjection\Container;
use PHPStan\DependencyInjection\MissingServiceException;

/**
 * @deprecated PHPStan 2.3.6 does not report unmatched inline ignores during partial analysis (https://github.com/phpstan/phpstan/issues/12328), so this formatter only passes the errors to the wrapped formatter
 */
final class FilterOutUnmatchedInlineIgnoresFormatter implements ErrorFormatter
{

    private readonly ErrorFormatter $originalFormatter;

    public function __construct(
        Container $container,
        string $wrappedFormatter,
    )
    {
        try {
            /** @var ErrorFormatter $formatter */
            $formatter = $container->getService('errorFormatter.' . $wrappedFormatter);
            $this->originalFormatter = $formatter;
        } catch (MissingServiceException $e) {
            throw new LogicException('Invalid error formatter given: ' . $wrappedFormatter, 0, $e);
        }
    }

    public function formatErrors(
        AnalysisResult $analysisResult,
        Output $output,
    ): int
    {
        return $this->originalFormatter->formatErrors($analysisResult, $output);
    }

}
