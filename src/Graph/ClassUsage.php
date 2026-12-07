<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Graph;

use LogicException;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Enum\MemberType;

/**
 * Usage of a class-like itself, for example a type hint, instanceof, catch or X::class.
 *
 * @immutable
 */
final class ClassUsage extends ClassMemberUsage
{

    /**
     * @param UsageOrigin $origin The place that references the class
     */
    public function __construct(
        UsageOrigin $origin,
        private readonly ClassRef $classRef,
    )
    {
        parent::__construct($origin);
    }

    public function getMemberType(): MemberType
    {
        return MemberType::CLASS_LIKE;
    }

    public function getMemberRef(): ClassRef
    {
        return $this->classRef;
    }

    public function getAccessType(): AccessType
    {
        return AccessType::READ;
    }

    public function isPropagating(): bool
    {
        return true;
    }

    public function concretizeMixedClassNameUsage(string $className): self
    {
        throw new LogicException('Class usage always has a known class name');
    }

}
