<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Compatibility;

use PHPStan\Command\Output;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BackwardCompatibilityCheckerTest extends TestCase
{

    public function testPrintsNothingWithoutDeprecatedParameter(): void
    {
        $output = $this->createMock(Output::class);
        $output->expects(self::never())->method('writeLineFormatted');

        $checker = new BackwardCompatibilityChecker([], trackMixedAccessParameterValue: null, offloadCollectorDataParameterValue: null);
        $checker->print($output);
    }

    #[DataProvider('provideOffloadCollectorDataValues')]
    public function testWarnsAboutOffloadCollectorData(bool $value): void
    {
        $written = '';
        $output = $this->createMock(Output::class);
        $output->method('writeLineFormatted')
            ->willReturnCallback(static function (string $line) use (&$written): void {
                $written .= $line . "\n";
            });

        $checker = new BackwardCompatibilityChecker([], trackMixedAccessParameterValue: null, offloadCollectorDataParameterValue: $value);
        $checker->print($output);

        self::assertStringContainsString("Parameter 'shipmonkDeadCode.cache.offloadCollectorData' is deprecated and has no effect.", $written);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function provideOffloadCollectorDataValues(): iterable
    {
        yield 'true' => [true];
        yield 'false' => [false];
    }

}
