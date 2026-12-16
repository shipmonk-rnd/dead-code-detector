<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Collector;

use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Attribute;
use PhpParser\Node\ComplexType;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\TraitUse;
use PhpParser\Node\UnionType;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Node\InClassNode;
use PHPStan\Node\InFunctionNode;
use PHPStan\Node\InPropertyHookNode;
use PHPStan\PhpDocParser\Ast\NodeTraverser as PhpDocNodeTraverser;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\FileTypeMapper;
use ShipMonk\PHPStan\DeadCode\Cache\UsageCacheStorage;
use ShipMonk\PHPStan\DeadCode\Excluder\ClassUsageExcluder;
use ShipMonk\PHPStan\DeadCode\Excluder\MemberUsageExcluder;
use ShipMonk\PHPStan\DeadCode\Graph\ClassUsage;
use ShipMonk\PHPStan\DeadCode\Graph\CollectedClassUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Visitor\PhpDocClassNameCollectingVisitor;
use function ltrim;
use function preg_match;
use function str_contains;
use function str_starts_with;
use function strtolower;

/**
 * Collects references to class-likes: type hints, PHPDoc types, new, static access, instanceof, catch, attributes,
 * extends, implements, trait use and strings that hold a class name.
 *
 * @implements Collector<Node, list<string>>
 */
final class ClassReferenceCollector implements Collector
{

    use BufferedUsageCollector;

    private const SPECIAL_NAMES = [
        'self' => true,
        'static' => true,
        'parent' => true,
    ];

    // lowercase names only: PHPStan resolves e.g. "Resource" to a class when such class exists
    private const PHPDOC_KEYWORDS = [
        'array' => true,
        'bool' => true,
        'boolean' => true,
        'callable' => true,
        'double' => true,
        'false' => true,
        'float' => true,
        'int' => true,
        'integer' => true,
        'iterable' => true,
        'list' => true,
        'mixed' => true,
        'never' => true,
        'null' => true,
        'numeric' => true,
        'object' => true,
        'resource' => true,
        'scalar' => true,
        'self' => true,
        'static' => true,
        'parent' => true,
        'string' => true,
        'true' => true,
        'void' => true,
    ];

    /**
     * "origin function + referenced class" pairs of the current buffer, one usage for each pair is enough
     *
     * @var array<string, true>
     */
    private array $bufferedReferences = [];

    /**
     * Classes that the code outside of classes of the current file already references.
     * Such code has no origin member, and each of its nodes flushes the buffer, so one usage for each class is enough.
     *
     * @var array<string, true>
     */
    private array $outOfClassReferences = [];

    private ?string $outOfClassReferencesFile = null;

    /**
     * lowercase class name => declared name, false when the class is not declared in the analysed paths
     *
     * @var array<string, string|false>
     */
    private array $analysedClassNames = [];

    /**
     * @param list<string> $analysedPaths
     * @param list<MemberUsageExcluder> $memberUsageExcluders
     */
    public function __construct(
        UsageCacheStorage $usageCacheStorage,
        private readonly ReflectionProvider $reflectionProvider,
        private readonly FileTypeMapper $fileTypeMapper,
        private readonly bool $enabled,
        private readonly array $analysedPaths,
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
        if (!$this->enabled) {
            return null;
        }

        if ($node instanceof InClassNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
            $this->registerClassLike($node->getOriginalNode(), $scope);

        } elseif ($node instanceof InClassMethodNode || $node instanceof InFunctionNode || $node instanceof InPropertyHookNode) { // @phpstan-ignore phpstanApi.instanceofAssumption, phpstanApi.instanceofAssumption, phpstanApi.instanceofAssumption
            $this->registerFunctionLike($node->getOriginalNode(), $scope);
            $this->registerPhpDoc($node->getOriginalNode(), $scope);

        } elseif ($node instanceof Closure || $node instanceof ArrowFunction) {
            $this->registerFunctionLike($node, $scope);

        } elseif (
            $node instanceof New_
            || $node instanceof StaticCall
            || $node instanceof StaticPropertyFetch
            || $node instanceof ClassConstFetch
            || $node instanceof Instanceof_
        ) {
            if ($node->class instanceof Name) {
                $this->registerName($node->class, $node, $scope);
            }

        } elseif ($node instanceof Catch_) {
            foreach ($node->types as $type) {
                $this->registerName($type, $node, $scope);
            }

        } elseif ($node instanceof Attribute) {
            $this->registerName($node->name, $node, $scope);

        } elseif ($node instanceof Property || $node instanceof ClassConst) {
            $this->registerType($node->type, $node, $scope);

        } elseif ($node instanceof TraitUse) {
            foreach ($node->traits as $trait) {
                $this->registerName($trait, $node, $scope);
            }

        } elseif ($node instanceof String_) {
            $this->registerString($node, $scope);
        }

        // PHPDoc of those nodes is registered in the scope of the class or the function itself
        if (!$node instanceof ClassLike && !$node instanceof ClassMethod && !$node instanceof Function_) {
            $this->registerPhpDoc($node, $scope);
        }

        $flushed = $this->tryFlushBuffer($node, $scope);

        if ($flushed !== null) {
            $this->bufferedReferences = [];
        }

        return $flushed;
    }

    private function registerClassLike(
        ClassLike $classLike,
        Scope $scope,
    ): void
    {
        if ($classLike instanceof Class_) {
            if ($classLike->extends !== null) {
                $this->registerName($classLike->extends, $classLike, $scope);
            }

            foreach ($classLike->implements as $interface) {
                $this->registerName($interface, $classLike, $scope);
            }

        } elseif ($classLike instanceof Interface_) {
            foreach ($classLike->extends as $interface) {
                $this->registerName($interface, $classLike, $scope);
            }

        } elseif ($classLike instanceof Enum_) {
            foreach ($classLike->implements as $interface) {
                $this->registerName($interface, $classLike, $scope);
            }
        }

        $this->registerPhpDoc($classLike, $scope);
    }

    private function registerFunctionLike(
        FunctionLike $functionLike,
        Scope $scope,
    ): void
    {
        foreach ($functionLike->getParams() as $param) {
            $this->registerType($param->type, $param, $scope);
        }

        $this->registerType($functionLike->getReturnType(), $functionLike, $scope);
    }

    private function registerType(
        Identifier|Name|ComplexType|null $type,
        Node $node,
        Scope $scope,
    ): void
    {
        if ($type instanceof Name) {
            $this->registerName($type, $node, $scope);

        } elseif ($type instanceof NullableType) {
            $this->registerType($type->type, $node, $scope);

        } elseif ($type instanceof UnionType || $type instanceof IntersectionType) {
            foreach ($type->types as $innerType) {
                $this->registerType($innerType, $node, $scope);
            }
        }
    }

    /**
     * A string that holds a fully qualified class name is how config arrays and factories often refer to a class
     */
    private function registerString(
        String_ $node,
        Scope $scope,
    ): void
    {
        $value = $node->value;

        if (!str_contains($value, '\\')) {
            return; // names without a namespace are too ambiguous
        }

        if (preg_match('~^\\\\?[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*(\\\\[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*)+$~', $value) !== 1) {
            return;
        }

        $this->registerClassName(ltrim($value, '\\'), $node, $scope);
    }

    private function registerPhpDoc(
        Node $node,
        Scope $scope,
    ): void
    {
        $docComment = $node->getDocComment();

        if ($docComment === null) {
            return;
        }

        foreach ($this->getPhpDocClassNames($docComment, $scope) as $className) {
            $this->registerClassName($className, $node, $scope);
        }
    }

    /**
     * @return list<string>
     */
    private function getPhpDocClassNames(
        Doc $docComment,
        Scope $scope,
    ): array
    {
        $function = $scope->getFunction();

        $resolvedPhpDoc = $this->fileTypeMapper->getResolvedPhpDoc(
            $scope->getFile(),
            $scope->isInClass() ? $scope->getClassReflection()->getName() : null,
            $scope->isInTrait() ? $scope->getTraitReflection()->getName() : null,
            $function !== null ? $function->getName() : null,
            $docComment->getText(),
        );

        $nameScope = $resolvedPhpDoc->getNullableNameScope();

        if ($nameScope === null) {
            return [];
        }

        $visitor = new PhpDocClassNameCollectingVisitor();
        (new PhpDocNodeTraverser([$visitor]))->traverse($resolvedPhpDoc->getPhpDocNodes());

        $classNames = [];

        foreach ($visitor->getNames() as $name) {
            if (isset(self::PHPDOC_KEYWORDS[$name]) || str_contains($name, '-') || str_starts_with($name, '$')) {
                continue;
            }

            if ($nameScope->getTemplateTypeMap()->hasType($name) || $nameScope->hasTypeAlias($name)) {
                continue;
            }

            $classNames[] = $nameScope->resolveStringName($name);
        }

        return $classNames;
    }

    private function registerName(
        Name $name,
        Node $node,
        Scope $scope,
    ): void
    {
        if (isset(self::SPECIAL_NAMES[$name->toLowerString()])) {
            return; // code of a class does not keep that class alive, and the parent is alive when the class is
        }

        $this->registerClassName($name->toString(), $node, $scope);
    }

    private function registerClassName(
        string $className,
        Node $node,
        Scope $scope,
    ): void
    {
        $analysedClassName = $this->getAnalysedClassName($className);

        if ($analysedClassName === null) {
            return;
        }

        if ($scope->isInClass()) {
            if ($scope->getClassReflection()->getName() === $analysedClassName) {
                return; // code of a class does not keep that class alive
            }

            $function = $scope->getFunction();
            $referenceKey = ($function !== null ? $function->getName() : '') . "\0" . $analysedClassName;

            if (isset($this->bufferedReferences[$referenceKey])) {
                return;
            }

            $this->bufferedReferences[$referenceKey] = true;

        } else {
            if ($this->outOfClassReferencesFile !== $scope->getFile()) {
                $this->outOfClassReferencesFile = $scope->getFile();
                $this->outOfClassReferences = [];
            }

            if (isset($this->outOfClassReferences[$analysedClassName])) {
                return;
            }

            $this->outOfClassReferences[$analysedClassName] = true;
        }

        $usage = new ClassUsage(
            UsageOrigin::createRegular($node, $scope),
            $analysedClassName,
        );

        $excluderName = null;

        foreach ($this->memberUsageExcluders as $excludedUsageDecider) {
            if ($excludedUsageDecider instanceof ClassUsageExcluder && $excludedUsageDecider->shouldExcludeClassUsage($usage, $node, $scope)) {
                $excluderName = $excludedUsageDecider->getIdentifier();
                break;
            }
        }

        $this->usages[] = new CollectedClassUsage($usage, $excluderName);
    }

    /**
     * The rule knows only classes of the analysed files, so references to other classes are not worth collecting.
     */
    private function getAnalysedClassName(string $className): ?string
    {
        $lowerClassName = strtolower($className);
        $cached = $this->analysedClassNames[$lowerClassName] ?? null;

        if ($cached !== null) {
            return $cached === false ? null : $cached;
        }

        $resolved = $this->resolveAnalysedClassName($className);
        $this->analysedClassNames[$lowerClassName] = $resolved ?? false;

        return $resolved;
    }

    private function resolveAnalysedClassName(string $className): ?string
    {
        if (!$this->reflectionProvider->hasClass($className)) {
            return null;
        }

        $classReflection = $this->reflectionProvider->getClass($className);

        if ($classReflection->isBuiltin() || $classReflection->isAnonymous()) {
            return null;
        }

        $fileName = $classReflection->getFileName();

        if ($fileName === null) {
            return null;
        }

        foreach ($this->analysedPaths as $path) {
            if (str_starts_with($fileName, $path)) {
                return $classReflection->getName();
            }
        }

        return null;
    }

}
