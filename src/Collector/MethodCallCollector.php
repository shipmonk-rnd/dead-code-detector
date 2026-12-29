<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Collector;

use PhpParser\Node;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\MethodCallableNode;
use PHPStan\Node\StaticMethodCallableNode;
use PHPStan\TrinaryLogic;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;
use ShipMonk\PHPStan\DeadCode\Cache\UsageCacheStorage;
use ShipMonk\PHPStan\DeadCode\Enum\Visibility;
use ShipMonk\PHPStan\DeadCode\Excluder\MemberUsageExcluder;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\CollectedUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Naming\CaseInsensitiveName;
use function array_map;
use function count;
use function current;
use function strtolower;

/**
 * @implements Collector<Node, list<string>>
 */
final class MethodCallCollector implements Collector
{

    use BufferedUsageCollector;

    /**
     * @param list<MemberUsageExcluder> $memberUsageExcluders
     */
    public function __construct(
        UsageCacheStorage $usageCacheStorage,
        private readonly array $memberUsageExcluders,
    )
    {
        $this->usageCacheStorage = $usageCacheStorage;
    }

    public function getNodeType(): string
    {
        return Node::class;
    }

    /**
     * @return non-empty-list<string>|null
     */
    public function processNode(
        Node $node,
        Scope $scope,
    ): ?array
    {
        if ($node instanceof MethodCallableNode) { // @phpstan-ignore-line ignore BC promise
            $this->registerMethodCall($node->getOriginalNode(), $scope);
        }

        if ($node instanceof StaticMethodCallableNode) { // @phpstan-ignore-line ignore BC promise
            $this->registerStaticCall($node->getOriginalNode(), $scope);
        }

        if ($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof New_) {
            $this->registerMethodCall($node, $scope);
        }

        if ($node instanceof StaticCall) {
            $this->registerStaticCall($node, $scope);
        }

        if ($node instanceof Array_) {
            $this->registerArrayCallable($node, $scope);
        }

        if ($node instanceof Clone_) {
            $this->registerClone($node, $scope);
        }

        if ($node instanceof FuncCall) {
            $this->registerFunctionCall($node, $scope);
        }

        if ($node instanceof Attribute) {
            $this->registerAttribute($node, $scope);
        }

        return $this->tryFlushBuffer($node, $scope);
    }

    /**
     * @param NullsafeMethodCall|MethodCall|New_ $methodCall
     */
    private function registerMethodCall(
        CallLike $methodCall,
        Scope $scope,
    ): void
    {
        $methodNames = $this->getMethodNames($methodCall, $scope);

        if ($methodCall instanceof New_) {
            if ($methodCall->class instanceof Expr) {
                $callerType = $scope->getType($methodCall);
                $possibleDescendantCall = null;

            } elseif ($methodCall->class instanceof Name) {
                $callerType = $scope->resolveTypeByName($methodCall->class);
                $possibleDescendantCall = strtolower($methodCall->class->toString()) === 'static';

            } else {
                return;
            }
        } else {
            $callerType = $scope->getType($methodCall->var);
            $possibleDescendantCall = null;
        }

        foreach ($methodNames as $methodName) {
            foreach ($this->getDeclaringTypesWithMethod($methodName, $callerType, TrinaryLogic::createNo(), $possibleDescendantCall) as $methodRef) {
                $this->registerUsage(
                    new ClassMethodUsage(
                        UsageOrigin::createRegular($methodCall, $scope),
                        $methodRef,
                    ),
                    $methodCall,
                    $scope,
                );
            }
        }
    }

    private function registerStaticCall(
        StaticCall $staticCall,
        Scope $scope,
    ): void
    {
        $methodNames = $this->getMethodNames($staticCall, $scope);

        if ($staticCall->class instanceof Expr) {
            $callerType = $scope->getType($staticCall->class);
            $possibleDescendantCall = null;

        } else {
            $callerType = $scope->resolveTypeByName($staticCall->class);
            $possibleDescendantCall = strtolower($staticCall->class->toString()) === 'static';
        }

        foreach ($methodNames as $methodName) {
            foreach ($this->getDeclaringTypesWithMethod($methodName, $callerType, TrinaryLogic::createYes(), $possibleDescendantCall) as $methodRef) {
                $this->registerUsage(
                    new ClassMethodUsage(
                        UsageOrigin::createRegular($staticCall, $scope),
                        $methodRef,
                    ),
                    $staticCall,
                    $scope,
                    $this->getMinimalVisibilityOfStaticAccess($staticCall->class, $scope),
                );
            }
        }
    }

    private function registerArrayCallable(
        Array_ $array,
        Scope $scope,
    ): void
    {
        if ($scope->getType($array)->isCallable()->yes()) {
            foreach ($scope->getType($array)->getConstantArrays() as $constantArray) {
                $caller = $constantArray->getOffsetValueType(new ConstantIntegerType(0));
                $methodNameType = $constantArray->getOffsetValueType(new ConstantIntegerType(1));

                $methodNames = [];

                foreach ($methodNameType->getConstantStrings() as $constantString) {
                    $methodNames[] = $constantString->getValue();
                }

                if ($methodNames === []) {
                    $methodNames = [null]; // unknown method name
                }

                foreach ($methodNames as $methodName) {
                    foreach ($this->getDeclaringTypesWithMethod($methodName, $caller, TrinaryLogic::createMaybe()) as $methodRef) {
                        $this->registerUsage(
                            new ClassMethodUsage(
                                UsageOrigin::createRegular($array, $scope),
                                $methodRef,
                            ),
                            $array,
                            $scope,
                            minimalVisibility: Visibility::PUBLIC, // PHP checks the visibility in the scope that invokes the callable
                        );
                    }
                }
            }
        }
    }

    private function registerAttribute(
        Attribute $node,
        Scope $scope,
    ): void
    {
        $this->registerUsage(
            new ClassMethodUsage(
                UsageOrigin::createRegular($node, $scope),
                new ClassMethodRef($scope->resolveName($node->name), '__construct', possibleDescendant: false),
            ),
            $node,
            $scope,
            minimalVisibility: Visibility::PUBLIC, // the engine creates the attribute instance
        );
    }

    private function registerClone(
        Clone_ $node,
        Scope $scope,
    ): void
    {
        $methodName = '__clone';
        $callerType = $scope->getType($node->expr);

        foreach ($this->getDeclaringTypesWithMethod($methodName, $callerType, TrinaryLogic::createNo()) as $methodRef) {
            $this->registerUsage(
                new ClassMethodUsage(
                    UsageOrigin::createRegular($node, $scope),
                    $methodRef,
                ),
                $node,
                $scope,
            );
        }
    }

    private function registerFunctionCall(
        FuncCall $node,
        Scope $scope,
    ): void
    {
        $args = $node->getArgs();
        if (count($args) === 0) {
            return;
        }

        $firstArg = current($args);

        if ($node->name instanceof Name) {
            $functionNames = [$node->name->toString()];
        } else {
            $nameType = $scope->getType($node->name);
            $functionNames = array_map(static fn (ConstantStringType $string): string => $string->getValue(), $nameType->getConstantStrings());
        }

        foreach ($functionNames as $functionName) {
            if (!CaseInsensitiveName::equals($functionName, 'clone')) {
                continue;
            }

            $callerType = $scope->getType($firstArg->value);

            foreach ($this->getDeclaringTypesWithMethod('__clone', $callerType, TrinaryLogic::createNo()) as $methodRef) {
                $this->registerUsage(
                    new ClassMethodUsage(
                        UsageOrigin::createRegular($node, $scope),
                        $methodRef,
                    ),
                    $node,
                    $scope,
                );
            }
        }
    }

    /**
     * @param NullsafeMethodCall|MethodCall|StaticCall|New_ $call
     * @return list<string|null>
     */
    private function getMethodNames(
        CallLike $call,
        Scope $scope,
    ): array
    {
        if ($call instanceof New_) {
            return ['__construct'];
        }

        if ($call->name instanceof Expr) {
            $possibleMethodNames = [];

            foreach ($scope->getType($call->name)->getConstantStrings() as $constantString) {
                $possibleMethodNames[] = $constantString->getValue();
            }

            return $possibleMethodNames === []
                ? [null] // unknown method name
                : $possibleMethodNames;
        }

        return [$call->name->toString()];
    }

    /**
     * @return list<ClassMethodRef<?string, ?string>>
     */
    private function getDeclaringTypesWithMethod(
        ?string $methodName,
        Type $type,
        TrinaryLogic $isStaticCall,
        ?bool $isPossibleDescendant = null,
    ): array
    {
        $typeNoNull = TypeCombinator::removeNull($type); // remove null to support nullsafe calls
        $typeNormalized = TypeUtils::toBenevolentUnion($typeNoNull); // extract possible calls even from Class|int
        $classReflections = $typeNormalized->getObjectTypeOrClassStringObjectType()->getObjectClassReflections();

        $result = [];

        foreach ($classReflections as $classReflection) {
            $possibleDescendant = $isPossibleDescendant ?? !$classReflection->isFinalByKeyword();
            $result[] = new ClassMethodRef($classReflection->getName(), $methodName, $possibleDescendant);
        }

        $canBeObjectCall = !$typeNoNull->isObject()->no() && !$isStaticCall->yes();
        $canBeClassStringCall = !$typeNoNull->isClassString()->no() && !$isStaticCall->no();

        if ($result === [] && ($canBeObjectCall || $canBeClassStringCall)) {
            $result[] = new ClassMethodRef(null, $methodName, possibleDescendant: true); // call over unknown type
        }

        return $result;
    }

    /**
     * @param Visibility::* $minimalVisibility
     */
    private function registerUsage(
        ClassMethodUsage $usage,
        Node $node,
        Scope $scope,
        int $minimalVisibility = Visibility::PRIVATE,
    ): void
    {
        $excluderName = null;

        foreach ($this->memberUsageExcluders as $excludedUsageDecider) {
            if ($excludedUsageDecider->shouldExclude($usage, $node, $scope)) {
                $excluderName = $excludedUsageDecider->getIdentifier();
                break;
            }
        }

        $this->usages[] = new CollectedUsage($usage, $excluderName, $this->limitByTraitAccess($minimalVisibility, $usage->getMemberRef(), $scope));
    }

}
