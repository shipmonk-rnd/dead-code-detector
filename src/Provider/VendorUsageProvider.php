<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Provider;

use Composer\Autoload\ClassLoader;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionMethod;
use ReflectionProperty;
use Reflector;
use ShipMonk\PHPStan\DeadCode\Naming\CaseInsensitiveName;
use ShipMonk\PHPStan\DeadCode\Reflection\ReflectionHelper;
use function array_keys;
use function str_starts_with;
use function ucfirst;

final class VendorUsageProvider extends ReflectionBasedMemberUsageProvider implements ActivatableUsageProvider
{

    private readonly bool $enabled;

    private readonly bool $markConstructors;

    /**
     * @var list<string>
     */
    private readonly array $vendorDirs;

    public function __construct(
        bool $enabled,
        bool $markConstructors,
    )
    {
        $this->enabled = $enabled;
        $this->markConstructors = $markConstructors;
        $this->vendorDirs = array_keys(ClassLoader::getRegisteredLoaders());
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function shouldMarkMethodAsUsed(ReflectionMethod $method): ?VirtualUsageData
    {
        // isConstructor() is true also for a method named as its class, which PHP 8 does not call as a constructor
        if (!$this->markConstructors && CaseInsensitiveName::equals($method->getName(), '__construct')) {
            return null;
        }

        return $this->shouldMarkMemberAsUsed($method);
    }

    protected function shouldMarkConstantAsUsed(ReflectionClassConstant $constant): ?VirtualUsageData
    {
        return $this->shouldMarkMemberAsUsed($constant);
    }

    protected function shouldMarkPropertyAsRead(ReflectionProperty $property): ?VirtualUsageData
    {
        return $this->shouldMarkMemberAsUsed($property);
    }

    protected function shouldMarkPropertyAsWritten(ReflectionProperty $property): ?VirtualUsageData
    {
        return $this->shouldMarkMemberAsUsed($property);
    }

    /**
     * @param ReflectionMethod|ReflectionClassConstant|ReflectionProperty $member
     */
    private function shouldMarkMemberAsUsed(Reflector $member): ?VirtualUsageData
    {
        $reflectionClass = $member->getDeclaringClass();
        $memberString = ucfirst(ReflectionHelper::getMemberType($member));
        $usage = VirtualUsageData::withNote($memberString . ' overrides vendor one, thus is expected to be used by vendor code');

        do {
            if ($this->isForeignMember($reflectionClass, $member)) {
                return $usage;
            }

            foreach ($reflectionClass->getInterfaces() as $interface) {
                if ($this->isForeignMember($interface, $member)) {
                    return $usage;
                }
            }

            foreach ($reflectionClass->getTraits() as $trait) {
                if ($this->isForeignMember($trait, $member)) {
                    return $usage;
                }
            }

            $reflectionClass = $reflectionClass->getParentClass();
        } while ($reflectionClass !== false);

        return null;
    }

    /**
     * @param ReflectionMethod|ReflectionClassConstant|ReflectionProperty $member
     * @param ReflectionClass<object> $reflectionClass
     */
    private function isForeignMember(
        ReflectionClass $reflectionClass,
        Reflector $member,
    ): bool
    {
        if ($member instanceof ReflectionMethod && !$reflectionClass->hasMethod($member->getName())) {
            return false;
        }

        if ($member instanceof ReflectionClassConstant && !$reflectionClass->hasConstant($member->getName())) {
            return false;
        }

        if ($member instanceof ReflectionProperty && !$reflectionClass->hasProperty($member->getName())) {
            return false;
        }

        if ($reflectionClass->getExtensionName() !== false) {
            return false; // many built-in classes have stubs in PHPStan (with filepath in vendor); BuiltinUsageProvider will handle them
        }

        $filePath = $reflectionClass->getFileName();
        if ($filePath === false) {
            return false;
        }

        if (str_starts_with($filePath, 'phar://')) {
            return true; // e.g. phpstan.phar, which does not have to be located in vendor
        }

        foreach ($this->vendorDirs as $vendorDir) {
            if (str_starts_with($filePath, $vendorDir)) {
                return true;
            }
        }

        return false;
    }

}
