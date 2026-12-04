<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Provider;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Node\MethodCallableNode;
use PHPStan\Node\StaticMethodCallableNode;
use PHPStan\TrinaryLogic;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;
use ReflectionEnum;
use ReflectionEnumBackedCase;
use ShipMonk\PHPStan\DeadCode\Graph\ClassConstantRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassConstantUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Naming\CaseInsensitiveName;
use UnitEnum;
use function array_filter;
use function is_int;
use function is_string;

final class EnumUsageProvider implements ActivatableUsageProvider
{

    public function __construct(
        private readonly bool $enabled,
    )
    {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getUsages(
        Node $node,
        Scope $scope,
    ): array
    {
        if ($node instanceof StaticMethodCallableNode || $node instanceof MethodCallableNode) { // @phpstan-ignore-line ignore BC promise
            return $this->getTryFromUsages($node->getOriginalNode(), $scope);
        }

        if ($node instanceof StaticCall || $node instanceof MethodCall) {
            return $this->getTryFromUsages($node, $scope);
        }

        return [];
    }

    /**
     * @param StaticCall|MethodCall $methodCall
     * @return list<ClassConstantUsage>
     */
    private function getTryFromUsages(
        CallLike $methodCall,
        Scope $scope,
    ): array
    {
        $methodNames = $this->getMethodNames($methodCall, $scope);
        $firstArgType = $this->getArgType($methodCall, $scope, 0);

        if ($methodCall instanceof StaticCall) {
            $callerType = $methodCall->class instanceof Expr
                ? $scope->getType($methodCall->class)
                : $scope->resolveTypeByName($methodCall->class);
        } else {
            $callerType = $scope->getType($methodCall->var);
        }

        $typeNoNull = TypeCombinator::removeNull($callerType); // remove null to support nullsafe calls
        $typeNormalized = TypeUtils::toBenevolentUnion($typeNoNull); // extract possible calls even from Class|int
        $classReflections = $typeNormalized->getObjectTypeOrClassStringObjectType()->getObjectClassReflections();

        $result = [];

        foreach ($methodNames as $methodName) {
            if ($methodName === null || !CaseInsensitiveName::isOneOf($methodName, ['tryFrom', 'from', 'cases'])) {
                continue;
            }

            foreach ($classReflections as $classReflection) {
                if (!$classReflection->isEnum()) {
                    continue;
                }

                $valueToCaseMapping = $this->getValueToEnumCaseMapping($classReflection->getNativeReflection());
                $triedValues = $firstArgType->getConstantScalarValues() === []
                    ? [null]
                    : array_filter($firstArgType->getConstantScalarValues(), static fn (bool|float|int|string|null $value): bool => is_string($value) || is_int($value));

                foreach ($triedValues as $value) {
                    $enumCase = $value === null ? null : $valueToCaseMapping[$value] ?? null;
                    $result[] = new ClassConstantUsage(
                        UsageOrigin::createRegular($methodCall, $scope),
                        new ClassConstantRef($classReflection->getName(), $enumCase, possibleDescendant: false, isEnumCase: TrinaryLogic::createYes()),
                    );
                }
            }
        }

        return $result;
    }

    /**
     * @param StaticCall|MethodCall $call
     * @return list<string|null>
     */
    private function getMethodNames(
        CallLike $call,
        Scope $scope,
    ): array
    {
        if ($call->name instanceof Expr) {
            $possibleMethodNames = [];

            foreach ($scope->getType($call->name)->getConstantStrings() as $constantString) {
                $possibleMethodNames[] = $constantString->getValue();
            }

            return $possibleMethodNames === []
                ? [null] // unknown method name
                : $possibleMethodNames;
        }

        return [$call->name->name];
    }

    /**
     * @param StaticCall|MethodCall $call
     */
    private function getArgType(
        CallLike $call,
        Scope $scope,
        int $position,
    ): Type
    {
        $arg = $call->getRawArgs()[$position] ?? null;

        if ($arg instanceof Arg) {
            return $scope->getType($arg->value);
        }

        return new MixedType(); // no argument, or a placeholder of a callable
    }

    /**
     * @param ReflectionEnum<UnitEnum> $enumReflection
     * @return array<array-key, string>
     */
    private function getValueToEnumCaseMapping(ReflectionEnum $enumReflection): array
    {
        $mapping = [];

        foreach ($enumReflection->getCases() as $enumCaseReflection) {
            if (!$enumCaseReflection instanceof ReflectionEnumBackedCase) {
                continue;
            }

            $mapping[$enumCaseReflection->getBackingValue()] = $enumCaseReflection->getName();
        }

        return $mapping;
    }

}
