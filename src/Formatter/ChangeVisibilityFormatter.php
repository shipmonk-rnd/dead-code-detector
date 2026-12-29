<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Formatter;

use PHPStan\Command\AnalysisResult;
use PHPStan\Command\ErrorFormatter\ErrorFormatter;
use PHPStan\Command\Output;
use ShipMonk\PHPStan\DeadCode\Enum\MemberType;
use ShipMonk\PHPStan\DeadCode\Enum\Visibility;
use ShipMonk\PHPStan\DeadCode\Transformer\ChangeVisibilityTransformer;
use ShipMonk\PHPStan\DeadCode\Transformer\FileSystem;
use ShipMonk\PHPStan\DeadCode\Visibility\UselessVisibilityAnalyser;
use function count;
use function in_array;

final class ChangeVisibilityFormatter implements ErrorFormatter
{

    private const IDENTIFIERS = [
        UselessVisibilityAnalyser::IDENTIFIER_METHOD,
        UselessVisibilityAnalyser::IDENTIFIER_CONSTANT,
        UselessVisibilityAnalyser::IDENTIFIER_PROPERTY,
    ];

    public function __construct(
        private readonly FileSystem $fileSystem,
    )
    {
    }

    public function formatErrors(
        AnalysisResult $analysisResult,
        Output $output,
    ): int
    {
        $internalErrors = $analysisResult->getInternalErrorObjects();

        foreach ($internalErrors as $internalError) {
            $output->writeLineFormatted('<error>' . $internalError->getMessage() . '</error>');
        }

        if (count($internalErrors) > 0) {
            $output->writeLineFormatted('');
            $output->writeLineFormatted('Fix listed internal errors first.');
            return 1;
        }

        $changesByFile = [];
        $membersCount = 0;

        foreach ($analysisResult->getFileSpecificErrors() as $fileSpecificError) {
            if (!in_array($fileSpecificError->getIdentifier(), self::IDENTIFIERS, true)) {
                continue;
            }

            /** @var array{className: string, memberName: string, memberType: value-of<MemberType>, newVisibility: int} $metadata */
            $metadata = $fileSpecificError->getMetadata();
            $file = $fileSpecificError->getTraitFilePath() ?? $fileSpecificError->getFilePath();

            $changesByFile[$file][$metadata['className']][$metadata['memberType']][$metadata['memberName']] = $metadata['newVisibility'];
            $membersCount++;

            $label = match ($metadata['newVisibility']) {
                Visibility::PROTECTED => 'protected',
                Visibility::PRIVATE => 'private',
                default => 'public',
            };
            $output->writeLineFormatted(" • Changed <fg=white>{$metadata['className']}::{$metadata['memberName']}</> to <fg=cyan>{$label}</>");
        }

        foreach ($changesByFile as $file => $changesByClass) {
            $transformer = new ChangeVisibilityTransformer($changesByClass);
            $this->fileSystem->write($file, $transformer->transformCode($this->fileSystem->read($file)));
        }

        $filesCount = count($changesByFile);
        $output->writeLineFormatted('');
        $output->writeLineFormatted("Changed visibility of {$membersCount} members in {$filesCount} files.");

        return 0;
    }

}
