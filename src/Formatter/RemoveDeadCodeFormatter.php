<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Formatter;

use PHPStan\Command\AnalysisResult;
use PHPStan\Command\ErrorFormatter\ErrorFormatter;
use PHPStan\Command\Output;
use ShipMonk\PHPStan\DeadCode\Enum\MemberType;
use ShipMonk\PHPStan\DeadCode\Error\BlackClass;
use ShipMonk\PHPStan\DeadCode\Error\BlackMember;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMemberUsage;
use ShipMonk\PHPStan\DeadCode\Graph\ClassUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Output\OutputEnhancer;
use ShipMonk\PHPStan\DeadCode\Rule\DeadCodeRule;
use ShipMonk\PHPStan\DeadCode\Transformer\FileSystem;
use ShipMonk\PHPStan\DeadCode\Transformer\RemoveDeadCodeTransformer;
use function array_keys;
use function count;

final class RemoveDeadCodeFormatter implements ErrorFormatter
{

    public function __construct(
        private readonly FileSystem $fileSystem,
        private readonly OutputEnhancer $outputEnhancer,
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

        $deadMembersByFiles = [];
        $deadClassesByFiles = [];

        foreach ($analysisResult->getFileSpecificErrors() as $fileSpecificError) {
            if (
                $fileSpecificError->getIdentifier() !== DeadCodeRule::IDENTIFIER_METHOD
                && $fileSpecificError->getIdentifier() !== DeadCodeRule::IDENTIFIER_CONSTANT
                && $fileSpecificError->getIdentifier() !== DeadCodeRule::IDENTIFIER_ENUM_CASE
                && $fileSpecificError->getIdentifier() !== DeadCodeRule::IDENTIFIER_PROPERTY_NEVER_READ
                && $fileSpecificError->getIdentifier() !== DeadCodeRule::IDENTIFIER_PROPERTY_NEVER_WRITTEN
                && $fileSpecificError->getIdentifier() !== DeadCodeRule::IDENTIFIER_CLASS
            ) {
                continue;
            }

            /** @var list<array{blackMember?: BlackMember, blackClass?: BlackClass, excludedUsages: list<ClassMemberUsage|ClassUsage>}> $metadata */
            $metadata = $fileSpecificError->getMetadata();

            foreach ($metadata as $deadMetadata) {
                $excludedUsages = $deadMetadata['excludedUsages'];

                if (isset($deadMetadata['blackClass'])) {
                    $blackClass = $deadMetadata['blackClass'];
                    $deadClassesByFiles[$blackClass->getFile()][$blackClass->getClassName()] = $excludedUsages;
                }

                if (isset($deadMetadata['blackMember'])) {
                    $blackMember = $deadMetadata['blackMember'];
                    $className = $blackMember->getMember()->getClassName();
                    $memberName = $blackMember->getMember()->getMemberName();
                    $type = $blackMember->getMember()->getMemberType()->value;

                    $deadMembersByFiles[$blackMember->getFile()][$className][$type][$memberName] = $excludedUsages;
                }
            }
        }

        $membersCount = 0;
        $classesCount = 0;
        $files = array_keys($deadMembersByFiles + $deadClassesByFiles);
        $filesCount = count($files);

        foreach ($files as $file) {
            $deadMembersByClass = $deadMembersByFiles[$file] ?? [];
            $deadClasses = $deadClassesByFiles[$file] ?? [];

            $transformer = new RemoveDeadCodeTransformer($deadMembersByClass, $deadClasses);
            $oldCode = $this->fileSystem->read($file);
            $newCode = $transformer->transformCode($oldCode);

            if ($newCode === null) {
                $this->fileSystem->delete($file);
            } else {
                $this->fileSystem->write($file, $newCode);
            }

            foreach ($deadClasses as $className => $excludedUsages) {
                $classesCount++;
                $deletedNote = $newCode === null ? ' (file deleted)' : '';

                $output->writeLineFormatted(" • Removed class <fg=white>$className</>$deletedNote");
                $this->printExcludedUsages($output, $excludedUsages);
            }

            foreach ($deadMembersByClass as $className => $deadMembersByType) {
                if (isset($deadClasses[$className])) {
                    continue; // its members are gone with it
                }

                foreach ($deadMembersByType as $memberType => $deadMembers) {
                    foreach ($deadMembers as $memberName => $excludedUsages) {
                        $membersCount++;
                        $memberString = $this->getMemberTypeString(MemberType::from($memberType));

                        $output->writeLineFormatted(" • Removed $memberString <fg=white>$className::$memberName</>");
                        $this->printExcludedUsages($output, $excludedUsages);
                    }
                }
            }
        }

        $memberPlural = $membersCount === 1 ? '' : 's';
        $filePlural = $filesCount === 1 ? '' : 's';
        $classPlural = $classesCount === 1 ? 'class' : 'classes';
        $classesNote = $classesCount > 0 ? "$classesCount dead $classPlural and " : '';

        $output->writeLineFormatted('');
        $output->writeLineFormatted("Removed {$classesNote}$membersCount dead member$memberPlural in $filesCount file$filePlural.");

        return 0;
    }

    /**
     * @param list<ClassMemberUsage|ClassUsage> $excludedUsages
     */
    private function printExcludedUsages(
        Output $output,
        array $excludedUsages,
    ): void
    {
        foreach ($excludedUsages as $excludedUsage) {
            $originLink = $this->getOriginLink($excludedUsage->getOrigin());

            if ($originLink === null) {
                continue;
            }

            $output->writeLineFormatted("<fg=yellow>   ! Excluded usage at {$originLink} left intact</>");
        }
    }

    private function getOriginLink(UsageOrigin $origin): ?string
    {
        if ($origin->getFile() === null || $origin->getLine() === null) {
            return null;
        }

        return $this->outputEnhancer->getOriginReference($origin);
    }

    private function getMemberTypeString(MemberType $memberType): string
    {
        return match ($memberType) {
            MemberType::METHOD => 'method',
            MemberType::CONSTANT => 'constant',
            MemberType::PROPERTY => 'property',
        };
    }

}
