<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Error;

use LogicException;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Enum\ClassLikeKind;
use ShipMonk\PHPStan\DeadCode\Graph\ClassConstantRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMemberRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMemberUsage;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassRef;
use ShipMonk\PHPStan\DeadCode\Graph\CollectedUsage;
use ShipMonk\PHPStan\DeadCode\Rule\DeadCodeRule;
use function array_keys;
use function count;
use function implode;

final class BlackMember
{

    /**
     * @var array<string, list<ClassMemberUsage>>
     */
    private array $excludedUsages = [];

    /**
     * @param ClassMemberRef<string, string>|ClassRef $member
     * @param ClassLikeKind|null $classLikeKind Set only when the member is the class-like itself
     */
    public function __construct(
        private readonly ClassMemberRef $member,
        private readonly AccessType $accessType,
        private readonly string $file,
        private readonly int $line,
        private readonly ?ClassLikeKind $classLikeKind = null,
    )
    {
        if ($member->isPossibleDescendant()) {
            throw new LogicException('Using possible descendant does not make sense here');
        }

        if ($member instanceof ClassConstantRef && $member->isEnumCase()->maybe()) {
            throw new LogicException('Black member cannot be unresolved, it references definition, not usage');
        }
    }

    /**
     * @return ClassMemberRef<string, string>|ClassRef
     */
    public function getMember(): ClassMemberRef
    {
        return $this->member;
    }

    public function getAccessType(): AccessType
    {
        return $this->accessType;
    }

    public function toHumanString(): string
    {
        if ($this->member instanceof ClassRef) {
            $kind = $this->classLikeKind ?? ClassLikeKind::CLASSS;
            return "{$kind->value} {$this->member->toHumanString()}";
        }

        return $this->member->toHumanString();
    }

    public function getFile(): string
    {
        return $this->file;
    }

    public function getLine(): int
    {
        return $this->line;
    }

    public function addExcludedUsage(CollectedUsage $excludedUsage): void
    {
        if (!$excludedUsage->isExcluded()) {
            throw new LogicException('Given usage is not excluded!');
        }

        $excludedBy = $excludedUsage->getExcludedBy();

        $this->excludedUsages[$excludedBy][] = $excludedUsage->getUsage();
    }

    public function getErrorIdentifier(): string
    {
        if ($this->member instanceof ClassConstantRef) {
            if ($this->member->isEnumCase()->yes()) {
                return DeadCodeRule::IDENTIFIER_ENUM_CASE;

            } elseif ($this->member->isEnumCase()->no()) {
                return DeadCodeRule::IDENTIFIER_CONSTANT;

            } else {
                throw new LogicException('Cannot happen, ensured in constructor');
            }

        } elseif ($this->member instanceof ClassMethodRef) {
            return DeadCodeRule::IDENTIFIER_METHOD;

        } elseif ($this->member instanceof ClassRef) {
            return DeadCodeRule::IDENTIFIER_CLASS;

        } elseif ($this->member instanceof ClassPropertyRef) {
            return $this->accessType === AccessType::READ
                ? DeadCodeRule::IDENTIFIER_PROPERTY_NEVER_READ
                : DeadCodeRule::IDENTIFIER_PROPERTY_NEVER_WRITTEN;

        } else {
            throw new LogicException('Unknown member type');
        }
    }

    public function getExclusionMessage(): string
    {
        if (count($this->excludedUsages) === 0) {
            return '';
        }

        $excluderNames = implode(', ', array_keys($this->excludedUsages));
        $plural = count($this->excludedUsages) > 1 ? 's' : '';

        return " (all usages excluded by {$excluderNames} excluder{$plural})";
    }

    /**
     * @return list<ClassMemberUsage>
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
