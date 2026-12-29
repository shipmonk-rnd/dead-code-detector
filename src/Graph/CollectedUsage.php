<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Graph;

use JsonException;
use LogicException;
use PHPStan\TrinaryLogic;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Enum\MemberType;
use ShipMonk\PHPStan\DeadCode\Enum\Visibility;
use TypeError;
use ValueError;
use function json_decode;
use function json_encode;
use const JSON_THROW_ON_ERROR;

final class CollectedUsage
{

    /**
     * @param Visibility::* $minimalVisibility
     */
    public function __construct(
        private readonly ClassMemberUsage $usage,
        private readonly ?string $excludedBy,
        private readonly int $minimalVisibility = Visibility::PRIVATE,
    )
    {
    }

    public function getUsage(): ClassMemberUsage
    {
        return $this->usage;
    }

    public function isExcluded(): bool
    {
        return $this->excludedBy !== null;
    }

    /**
     * The visibility that the member needs because of the kind of this usage, no matter where the usage is.
     * - public: PHP does not check the visibility in the scope of the usage origin
     *   (a call made by a framework, a callable array, json_encode() of an object)
     * - protected: access through static:: in a class that can have descendants
     * - private: no limit, the origin of the usage decides
     *
     * @return Visibility::*
     */
    public function getMinimalVisibility(): int
    {
        return $this->minimalVisibility;
    }

    public function getExcludedBy(): string
    {
        if ($this->excludedBy === null) {
            throw new LogicException('Usage is not excluded, use isExcluded() before calling this method');
        }

        return $this->excludedBy;
    }

    public function concretizeMixedClassNameUsage(string $className): self
    {
        return new self(
            $this->usage->concretizeMixedClassNameUsage($className),
            $this->excludedBy,
            $this->minimalVisibility,
        );
    }

    /**
     * Scope file is passed to optimize transferred data size (and thus result cache size)
     * - PHPStan itself transfers all collector data along with scope file
     * - thus if our data match those already-transferred ones, lets omit those
     *
     * @see https://github.com/phpstan/phpstan-src/blob/2fe4e0f94e75fe8844a21fdb81799f01f0591dfe/src/Analyser/FileAnalyser.php#L198
     */
    public function serialize(string $scopeFile): string
    {
        $origin = $this->usage->getOrigin();
        $memberRef = $this->usage->getMemberRef();

        // a flat list: deserialize() reads the values by position, which is much faster than nested arrays with keys
        $data = [
            $this->excludedBy,
            $this->usage->getMemberType()->value,
            $this->usage->getAccessType()->value,
            $this->usage->isPropagating(),
            $origin->getClassName(),
            $origin->getMemberName(),
            $origin->getMemberType()?->value,
            $origin->getAccessType()?->value,
            $origin->getFile() === $scopeFile ? '_' : $origin->getFile(),
            $origin->getLine(),
            $origin->getProvider(),
            $origin->getNote(),
            $memberRef->getClassName(),
            $memberRef->getMemberName(),
            $memberRef->isPossibleDescendant(),
            $memberRef instanceof ClassConstantRef ? $this->serializeTrinary($memberRef->isEnumCase()) : null,
        ];

        if ($this->minimalVisibility !== Visibility::PRIVATE) {
            $data[] = $this->minimalVisibility; // the common value is left out to keep the cache small
        }

        try {
            return json_encode($data, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new LogicException('Serialization failure: ' . $e->getMessage(), 0, $e);
        }
    }

    public static function deserialize(
        string $data,
        string $scopeFile,
    ): self
    {
        try {
            /** @var array{string|null, value-of<MemberType>, value-of<AccessType>, bool, string|null, string|null, value-of<MemberType>|null, value-of<AccessType>|null, string|null, int|null, string|null, string|null, string|null, string, bool, int|null, 16?: Visibility::*} $result */
            $result = json_decode($data, associative: true, depth: 2, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new LogicException(
                'Deserialization failure: ' . $e->getMessage() . '. Please clear the PHPStan result cache and re-run the analysis.',
                0,
                $e,
            );
        }

        [
            $excludedBy,
            $memberType,
            $accessType,
            $callsHook,
            $originClassName,
            $originMemberName,
            $originMemberType,
            $originAccessType,
            $originFile,
            $originLine,
            $originProvider,
            $originNote,
            $className,
            $memberName,
            $possibleDescendant,
            $isEnumCase,
        ] = $result;
        $minimalVisibility = $result[16] ?? Visibility::PRIVATE;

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

            $usage = match (MemberType::from($memberType)) {
                MemberType::CONSTANT => new ClassConstantUsage(
                    $origin,
                    new ClassConstantRef(
                        $className,
                        $memberName,
                        $possibleDescendant,
                        self::deserializeTrinary($isEnumCase ?? throw new LogicException('Deserialization failure: constant usage without enum case flag')),
                    ),
                ),
                MemberType::METHOD => new ClassMethodUsage(
                    $origin,
                    new ClassMethodRef($className, $memberName, $possibleDescendant),
                ),
                MemberType::PROPERTY => new ClassPropertyUsage(
                    $origin,
                    new ClassPropertyRef($className, $memberName, $possibleDescendant),
                    AccessType::from($accessType),
                    $callsHook,
                ),
            };
        } catch (TypeError | ValueError $e) {
            throw new LogicException('Deserialization failure: ' . $e->getMessage(), 0, $e);
        }

        return new self($usage, $excludedBy, $minimalVisibility);
    }

    private function serializeTrinary(TrinaryLogic $isEnumCaseFetch): int
    {
        return match (true) {
            $isEnumCaseFetch->no() => -1,
            $isEnumCaseFetch->yes() => 1,
            default => 0,
        };
    }

    public static function deserializeTrinary(int $value): TrinaryLogic
    {
        return match ($value) {
            -1 => TrinaryLogic::createNo(),
            1 => TrinaryLogic::createYes(),
            default => TrinaryLogic::createMaybe(),
        };
    }

}
