<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Formatter;

use LogicException;
use PHPStan\Command\AnalysisResult;
use PHPStan\Command\ErrorFormatter\ErrorFormatter;
use PHPStan\Command\Output;
use PHPStan\DependencyInjection\Container;
use PHPStan\DependencyInjection\MissingServiceException;
use PHPStan\Diagnose\DiagnoseExtension;

/**
 * @deprecated PHPStan 2.3.6 does not report unmatched inline ignores during partial analysis (https://github.com/phpstan/phpstan/issues/12328), so this formatter only passes the errors to the wrapped formatter
 */
final class FilterOutUnmatchedInlineIgnoresFormatter implements ErrorFormatter, DiagnoseExtension
{

    private bool $used = false;

    public function __construct(
        private readonly Container $container,
        private readonly string $wrappedFormatter,
    )
    {
    }

    public function formatErrors(
        AnalysisResult $analysisResult,
        Output $output,
    ): int
    {
        $this->used = true;

        return $this->getWrappedFormatter()->formatErrors($analysisResult, $output);
    }

    /**
     * PHPStan calls this with -vvv after formatErrors(), and writes it to stderr, so it does not break machine-readable output
     */
    public function print(Output $output): void
    {
        if (!$this->used) {
            return;
        }

        $output->writeLineFormatted('');
        $output->writeLineFormatted("<fg=yellow>Error format 'filterOutUnmatchedInlineIgnoresDuringPartialAnalysis' is deprecated and has no effect since PHPStan 2.3.6. Use the '{$this->wrappedFormatter}' error format directly.</>");
    }

    /**
     * Resolved lazily: the diagnose extension tag creates this service in every -vvv run, also when another formatter is used
     */
    private function getWrappedFormatter(): ErrorFormatter
    {
        try {
            /** @var ErrorFormatter $formatter */
            $formatter = $this->container->getService('errorFormatter.' . $this->wrappedFormatter);
            return $formatter;
        } catch (MissingServiceException $e) {
            throw new LogicException('Invalid error formatter given: ' . $this->wrappedFormatter, 0, $e);
        }
    }

}
