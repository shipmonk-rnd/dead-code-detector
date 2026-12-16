<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Graph;

/**
 * Usage of a class-like itself, for example a type hint, instanceof, catch or X::class.
 *
 * @immutable
 */
final class ClassUsage
{

    /**
     * @param UsageOrigin $origin The place that references the class
     * @param string $className The referenced class
     */
    public function __construct(
        private readonly UsageOrigin $origin,
        private readonly string $className,
    )
    {
    }

    public function getOrigin(): UsageOrigin
    {
        return $this->origin;
    }

    public function getClassName(): string
    {
        return $this->className;
    }

}
