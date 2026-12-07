<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Provider;

use PHPStan\DependencyInjection\Container;
use ReflectionClass;
use ReflectionMethod;

final class PhpStanUsageProvider extends ReflectionBasedMemberUsageProvider implements ActivatableUsageProvider
{

    public function __construct(
        private readonly bool $enabled,
        private readonly Container $container,
    )
    {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    protected function shouldMarkClassAsUsed(ReflectionClass $class): ?VirtualUsageData
    {
        if ($this->container->findServiceNamesByType($class->getName()) !== []) {
            return VirtualUsageData::withNote('Registered in PHPStan DI container');
        }

        return null;
    }

    public function shouldMarkMethodAsUsed(ReflectionMethod $method): ?VirtualUsageData
    {
        return $this->isConstructorCallInPhpStanDic($method);
    }

    private function isConstructorCallInPhpStanDic(ReflectionMethod $method): ?VirtualUsageData
    {
        if (!$method->isConstructor()) {
            return null;
        }

        if ($this->container->findServiceNamesByType($method->getDeclaringClass()->getName()) !== []) {
            return VirtualUsageData::withNote('Constructor call from PHPStan DI container');
        }

        return null;
    }

}
