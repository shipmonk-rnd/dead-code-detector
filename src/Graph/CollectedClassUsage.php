<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Graph;

use JsonException;
use LogicException;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Enum\MemberType;
use TypeError;
use ValueError;
use function json_decode;
use function json_encode;
use function str_starts_with;
use function strlen;
use function substr;
use const JSON_THROW_ON_ERROR;

final class CollectedClassUsage
{

    /**
     * Distinguishes the record from a record of CollectedUsage, which starts with [
     */
    private const SERIALIZED_PREFIX = 'class';

    public function __construct(
        private readonly ClassUsage $usage,
        private readonly ?string $excludedBy,
    )
    {
    }

    public function getUsage(): ClassUsage
    {
        return $this->usage;
    }

    public function isExcluded(): bool
    {
        return $this->excludedBy !== null;
    }

    public function getExcludedBy(): string
    {
        if ($this->excludedBy === null) {
            throw new LogicException('Usage is not excluded, use isExcluded() before calling this method');
        }

        return $this->excludedBy;
    }

    public static function isSerializedClassUsage(string $data): bool
    {
        return str_starts_with($data, self::SERIALIZED_PREFIX);
    }

    /**
     * @see CollectedUsage::serialize() for the reason of the scope file
     */
    public function serialize(string $scopeFile): string
    {
        $origin = $this->usage->getOrigin();

        $data = [
            $this->excludedBy,
            $origin->getClassName(),
            $origin->getMemberName(),
            $origin->getMemberType()?->value,
            $origin->getAccessType()?->value,
            $origin->getFile() === $scopeFile ? '_' : $origin->getFile(),
            $origin->getLine(),
            $origin->getProvider(),
            $origin->getNote(),
            $this->usage->getClassName(),
        ];

        try {
            return self::SERIALIZED_PREFIX . json_encode($data, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new LogicException('Serialization failure: ' . $e->getMessage(), 0, $e);
        }
    }

    public static function deserialize(
        string $data,
        string $scopeFile,
    ): self
    {
        if (!self::isSerializedClassUsage($data)) {
            throw new LogicException("Deserialization failure: '$data' is not a class usage");
        }

        try {
            /** @var array{string|null, string|null, string|null, value-of<MemberType>|null, value-of<AccessType>|null, string|null, int|null, string|null, string|null, string} $result */
            $result = json_decode(substr($data, strlen(self::SERIALIZED_PREFIX)), associative: true, depth: 2, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new LogicException(
                'Deserialization failure: ' . $e->getMessage() . '. Please clear the PHPStan result cache and re-run the analysis.',
                0,
                $e,
            );
        }

        [
            $excludedBy,
            $originClassName,
            $originMemberName,
            $originMemberType,
            $originAccessType,
            $originFile,
            $originLine,
            $originProvider,
            $originNote,
            $className,
        ] = $result;

        try {
            $origin = new UsageOrigin(
                $originClassName,
                $originMemberName,
                $originMemberType !== null ? MemberType::from($originMemberType) : null,
                $originAccessType !== null ? AccessType::from($originAccessType) : null,
                $originFile === '_' ? $scopeFile : $originFile,
                $originLine,
                $originProvider,
                $originNote,
            );

            return new self(new ClassUsage($origin, $className), $excludedBy);
        } catch (TypeError | ValueError $e) {
            throw new LogicException('Deserialization failure: ' . $e->getMessage(), 0, $e);
        }
    }

}
