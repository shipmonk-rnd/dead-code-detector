<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Error;

use LogicException;
use ShipMonk\PHPStan\DeadCode\Enum\ClassLikeKind;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMemberUsage;
use ShipMonk\PHPStan\DeadCode\Graph\ClassUsage;
use ShipMonk\PHPStan\DeadCode\Graph\CollectedClassUsage;
use ShipMonk\PHPStan\DeadCode\Graph\CollectedUsage;
use ShipMonk\PHPStan\DeadCode\Rule\DeadCodeRule;
use function array_keys;
use function count;
use function implode;

final class BlackClass
{

    /**
     * Usages of the class, and usages of its members that name the class
     *
     * @var array<string, list<ClassUsage|ClassMemberUsage>>
     */
    private array $excludedUsages = [];

    public function __construct(
        private readonly string $className,
        private readonly ClassLikeKind $kind,
        private readonly string $file,
        private readonly int $line,
    )
    {
    }

    public function getClassName(): string
    {
        return $this->className;
    }

    public function getKind(): ClassLikeKind
    {
        return $this->kind;
    }

    public function getFile(): string
    {
        return $this->file;
    }

    public function getLine(): int
    {
        return $this->line;
    }

    public function addExcludedUsage(CollectedClassUsage|CollectedUsage $excludedUsage): void
    {
        if (!$excludedUsage->isExcluded()) {
            throw new LogicException('Given usage is not excluded!');
        }

        $this->excludedUsages[$excludedUsage->getExcludedBy()][] = $excludedUsage->getUsage();
    }

    public function getErrorIdentifier(): string
    {
        return DeadCodeRule::IDENTIFIER_CLASS;
    }

    public function getExclusionMessage(): string
    {
        if ($this->excludedUsages === []) {
            return '';
        }

        $excluderNames = implode(', ', array_keys($this->excludedUsages));
        $plural = count($this->excludedUsages) > 1 ? 's' : '';

        return " (all usages excluded by {$excluderNames} excluder{$plural})";
    }

    /**
     * @return list<ClassUsage|ClassMemberUsage>
     */
    public function getExcludedUsages(): array
    {
        $result = [];

        foreach ($this->excludedUsages as $usages) {
            foreach ($usages as $usage) {
                $result[] = $usage;
            }
        }

        return $result;
    }

}
