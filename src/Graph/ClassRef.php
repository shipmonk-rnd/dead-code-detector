<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Graph;

use LogicException;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Enum\MemberType;

/**
 * Reference to a class-like itself, not to one of its members.
 *
 * @template-extends ClassMemberRef<string, null>
 */
final class ClassRef extends ClassMemberRef
{

    private const KEY_PREFIX = 't';

    public function __construct(string $className)
    {
        parent::__construct($className, null, possibleDescendant: false);
    }

    public static function buildKey(string $className): string
    {
        return self::KEY_PREFIX . '/' . $className;
    }

    public function toHumanString(): string
    {
        return $this->getClassName();
    }

    /**
     * @return list<string>
     */
    public function toKeys(AccessType $accessType): array
    {
        return [self::buildKey($this->getClassName())];
    }

    protected function getKeyPrefixes(AccessType $accessType): array
    {
        return [self::KEY_PREFIX];
    }

    public function getMemberType(): MemberType
    {
        return MemberType::CLASS_LIKE;
    }

    public function withKnownNames(
        string $className,
        string $memberName,
    ): self
    {
        throw new LogicException('Class reference has no member');
    }

    public function withKnownClass(string $className): self
    {
        return new self($className);
    }

    public function withKnownMember(string $memberName): self
    {
        throw new LogicException('Class reference has no member');
    }

}
