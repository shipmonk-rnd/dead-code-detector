<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Provider;

use Composer\InstalledVersions;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp\Coalesce;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMemberUsage;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Reflection\ReflectionHelper;
use function sprintf;
use function strtolower;

final class LatteUsageProvider implements ActivatableUsageProvider
{

    private const ENGINE_CLASS = 'Latte\Engine';
    private const NETTE_TEMPLATE_CLASS = 'Nette\Bridges\ApplicationLatte\Template';
    private const NETTE_TEMPLATE_INTERFACE = 'Nette\Application\UI\Template';

    private const ENGINE_PARAMETERS_ARG_INDEXES = [
        'render' => 1,
        'rendertostring' => 1,
        'createtemplate' => 1,
    ];

    private const NETTE_TEMPLATE_PARAMETERS_ARG_INDEXES = [
        'render' => 1,
        'rendertostring' => 1,
        'setparameters' => 0,
        'add' => 1,
    ];

    /**
     * Nette\Bridges\ApplicationLatte\TemplateFactory writes these variables to each template that declares them as properties
     */
    private const NETTE_TEMPLATE_DEFAULT_VARIABLES = [
        'user',
        'baseUrl',
        'basePath',
        'flashes',
        'control',
        'presenter',
    ];

    private readonly ReflectionProvider $reflectionProvider;

    private readonly TemplateViewDataTraverser $traverser;

    private readonly bool $enabled;

    public function __construct(
        ReflectionProvider $reflectionProvider,
        TemplateViewDataTraverser $traverser,
        ?bool $enabled,
    )
    {
        $this->reflectionProvider = $reflectionProvider;
        $this->traverser = $traverser;
        $this->enabled = $enabled ?? InstalledVersions::isInstalled('latte/latte');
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
        if ($node instanceof InClassNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
            return $this->getUsagesFromClass($node->getClassReflection());
        }

        if ($node instanceof MethodCall) {
            return $this->getUsagesFromRenderCall($node, $scope);
        }

        if ($node instanceof Assign || $node instanceof Coalesce) {
            return $this->getUsagesFromTemplatePropertyAssign($node, $scope);
        }

        return [];
    }

    /**
     * @return list<ClassMemberUsage>
     */
    private function getUsagesFromClass(ClassReflection $classReflection): array
    {
        $usages = [];
        $nativeReflection = $classReflection->getNativeReflection();
        $className = $nativeReflection->getName();

        // Engine::render() registers these methods of the passed parameters object as filters/functions
        foreach ($nativeReflection->getMethods() as $method) {
            if ($method->getDeclaringClass()->getName() !== $className || !$method->isPublic()) {
                continue;
            }

            if (ReflectionHelper::hasAttribute($method, 'Latte\Attributes\TemplateFilter')) {
                $usages[] = $this->createMethodUsage($className, $method->getName(), 'Latte filter via #[TemplateFilter] attribute');
            }

            if (ReflectionHelper::hasAttribute($method, 'Latte\Attributes\TemplateFunction')) {
                $usages[] = $this->createMethodUsage($className, $method->getName(), 'Latte function via #[TemplateFunction] attribute');
            }
        }

        // Typed template: Template::render() passes $this to Engine::render(), which exposes its public properties as template variables.
        // The declared property types are not traversed: values get into the template by assignments, which are traversed instead.
        if ($classReflection->is(self::NETTE_TEMPLATE_CLASS) && $className !== self::NETTE_TEMPLATE_CLASS) {
            $note = sprintf('Latte typed template %s', $className);
            $usages = [...$usages, ...$this->getPropertyVariableUsages($classReflection, $note, declaredOnly: true, traversePropertyTypes: false)];
            $usages = [...$usages, ...$this->getDefaultVariableWriteUsages($classReflection)];
        }

        return $usages;
    }

    /**
     * @return list<ClassPropertyUsage>
     */
    private function getDefaultVariableWriteUsages(ClassReflection $classReflection): array
    {
        $usages = [];
        $className = $classReflection->getName();
        $note = sprintf('Latte typed template %s, written by Nette TemplateFactory', $className);

        foreach (self::NETTE_TEMPLATE_DEFAULT_VARIABLES as $propertyName) {
            if (!$classReflection->hasNativeProperty($propertyName)) {
                continue;
            }

            $property = $classReflection->getNativeProperty($propertyName);

            if ($property->getDeclaringClass()->getName() !== $className || !$property->isPublic() || $property->isStatic()) {
                continue;
            }

            $usages[] = new ClassPropertyUsage(
                UsageOrigin::createVirtual($this, VirtualUsageData::withNote($note)),
                new ClassPropertyRef($className, $propertyName, possibleDescendant: false),
                AccessType::WRITE,
            );
        }

        return $usages;
    }

    /**
     * Latte gives the public properties of an object to the template as variables, but not the object itself.
     * Thus the template can read the properties, but it cannot call methods of the object.
     *
     * @param non-empty-string $note
     * @return list<ClassMemberUsage>
     */
    private function getPropertyVariableUsages(
        ClassReflection $classReflection,
        string $note,
        bool $declaredOnly,
        bool $traversePropertyTypes,
    ): array
    {
        $usages = [];
        $nativeReflection = $classReflection->getNativeReflection();
        $className = $nativeReflection->getName();

        foreach ($nativeReflection->getProperties() as $property) {
            if (!$property->isPublic() || $property->isStatic()) {
                continue;
            }

            if ($declaredOnly && $property->getDeclaringClass()->getName() !== $className) {
                continue;
            }

            $usages[] = new ClassPropertyUsage(
                UsageOrigin::createVirtual($this, VirtualUsageData::withNote($note)),
                new ClassPropertyRef($className, $property->getName(), possibleDescendant: false),
                AccessType::READ,
            );

            if (!$traversePropertyTypes) {
                continue;
            }

            $propertyType = $classReflection->getNativeProperty($property->getName())->getReadableType();
            $usages = [
                ...$usages,
                ...$this->traverser->getUsages($propertyType->getReferencedClasses(), "{$note}::\${$property->getName()}", $this),
            ];
        }

        return $usages;
    }

    /**
     * @return list<ClassMemberUsage>
     */
    private function getUsagesFromRenderCall(
        MethodCall $node,
        Scope $scope,
    ): array
    {
        if (!$node->name instanceof Identifier) {
            return [];
        }

        $methodName = strtolower($node->name->toString());

        foreach ($scope->getType($node->var)->getObjectClassNames() as $className) {
            if (!$this->reflectionProvider->hasClass($className)) {
                continue;
            }

            $classReflection = $this->reflectionProvider->getClass($className);

            if ($classReflection->is(self::ENGINE_CLASS)) {
                $parametersArg = $this->getArg($node, self::ENGINE_PARAMETERS_ARG_INDEXES[$methodName] ?? null);

                return $parametersArg === null ? [] : $this->getUsagesFromEngineParameters($parametersArg->value, $node, $scope);
            }

            if ($classReflection->is(self::NETTE_TEMPLATE_CLASS)) {
                $parametersArg = $this->getArg($node, self::NETTE_TEMPLATE_PARAMETERS_ARG_INDEXES[$methodName] ?? null);

                return $parametersArg === null ? [] : $this->traverseExpression($parametersArg->value, $node, $scope);
            }
        }

        return [];
    }

    private function getArg(
        MethodCall $node,
        ?int $index,
    ): ?Arg
    {
        if ($index === null) {
            return null;
        }

        return $node->getArgs()[$index] ?? null;
    }

    /**
     * Latte\Helpers::resolveParams() turns an object into template variables with get_object_vars().
     *
     * @return list<ClassMemberUsage>
     */
    private function getUsagesFromEngineParameters(
        Expr $parametersExpr,
        Node $node,
        Scope $scope,
    ): array
    {
        $parametersType = $scope->getType($parametersExpr);

        if (!$parametersType->isObject()->yes()) {
            return $this->traverseExpression($parametersExpr, $node, $scope);
        }

        $usages = [];
        $rootContext = $this->getRootContext($node, $scope);

        foreach ($parametersType->getObjectClassReflections() as $classReflection) {
            $note = "{$rootContext} -> {$classReflection->getNativeReflection()->getShortName()}";
            $usages = [...$usages, ...$this->getPropertyVariableUsages($classReflection, $note, declaredOnly: false, traversePropertyTypes: true)];
        }

        return $usages;
    }

    /**
     * Handles $template->foo = $value; $template->foo[] = $value; $template->foo ??= $value; (both dynamic and declared properties of a template)
     *
     * @return list<ClassMemberUsage>
     */
    private function getUsagesFromTemplatePropertyAssign(
        Assign|Coalesce $node,
        Scope $scope,
    ): array
    {
        $target = $node->var;

        while ($target instanceof ArrayDimFetch) {
            $target = $target->var;
        }

        if (!$target instanceof PropertyFetch) {
            return [];
        }

        $isTemplate = false;

        foreach ($scope->getType($target->var)->getObjectClassNames() as $className) {
            if (!$this->reflectionProvider->hasClass($className)) {
                continue;
            }

            $classReflection = $this->reflectionProvider->getClass($className);

            if ($classReflection->is(self::NETTE_TEMPLATE_CLASS) || $classReflection->is(self::NETTE_TEMPLATE_INTERFACE)) {
                $isTemplate = true;
                break;
            }
        }

        if (!$isTemplate) {
            return [];
        }

        return $this->traverseExpression($node->expr, $node, $scope);
    }

    /**
     * @return list<ClassMemberUsage>
     */
    private function traverseExpression(
        Expr $expr,
        Node $node,
        Scope $scope,
    ): array
    {
        $referencedClassNames = $scope->getType($expr)->getReferencedClasses();

        return $this->traverser->getUsages($referencedClassNames, $this->getRootContext($node, $scope), $this);
    }

    /**
     * @return non-empty-string
     */
    private function getRootContext(
        Node $node,
        Scope $scope,
    ): string
    {
        $functionName = $scope->getFunctionName();

        if (!$scope->isInClass() || $functionName === null) {
            return 'unknown';
        }

        return "{$scope->getClassReflection()->getName()}::{$functionName}({$node->getStartLine()})";
    }

    private function createMethodUsage(
        string $className,
        string $methodName,
        string $note,
    ): ClassMethodUsage
    {
        return new ClassMethodUsage(
            UsageOrigin::createVirtual($this, VirtualUsageData::withNote($note)),
            new ClassMethodRef($className, $methodName, possibleDescendant: false),
        );
    }

}
