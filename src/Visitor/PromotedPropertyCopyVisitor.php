<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Visitor;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PhpParser\NodeVisitorAbstract;
use function array_pop;
use function array_values;
use function end;
use function in_array;
use function is_string;

/**
 * Marks new self($object->prop), where the fetched value only moves to the same promoted property of the new instance.
 */
final class PromotedPropertyCopyVisitor extends NodeVisitorAbstract
{

    public const IS_PROMOTED_PROPERTY_COPY = '_sm_is_promoted_property_copy';

    private const FUNCTIONS_READING_ANY_VARIABLE = ['compact', 'func_get_arg', 'func_get_args', 'get_defined_vars'];

    /**
     * @var list<array{className: string|null, parameterPositions: array<string, int>}>
     */
    private array $classStack = [];

    public function beforeTraverse(array $nodes): ?array
    {
        $this->classStack = [];
        return null;
    }

    public function enterNode(Node $node): ?Node
    {
        if ($node instanceof ClassLike) {
            $this->classStack[] = [
                'className' => $node->name !== null ? $node->namespacedName?->toLowerString() : null, // not initialized in anonymous classes
                'parameterPositions' => $this->getCopyOnlyParameterPositions($node),
            ];
        }

        if ($node instanceof New_) {
            $this->markCopies($node);
        }

        return null;
    }

    public function leaveNode(Node $node): ?Node
    {
        if ($node instanceof ClassLike) {
            array_pop($this->classStack);
        }

        return null;
    }

    private function markCopies(New_ $node): void
    {
        $class = end($this->classStack);

        if ($class === false || !$node->class instanceof Name) {
            return;
        }

        if (!in_array($node->class->toLowerString(), ['self', $class['className']], true)) {
            return;
        }

        foreach (array_values($node->args) as $position => $arg) {
            if (!$arg instanceof Arg || $arg->unpack) { // positions after unpacking are unknown
                return;
            }

            $value = $arg->value;

            if (!$value instanceof PropertyFetch && !$value instanceof NullsafePropertyFetch) {
                continue;
            }

            if (!$value->name instanceof Identifier) {
                continue;
            }

            $propertyName = $value->name->toString();
            $parameterPosition = $class['parameterPositions'][$propertyName] ?? null;

            if ($parameterPosition === null) {
                continue;
            }

            $fillsSameProperty = $arg->name !== null
                ? $arg->name->toString() === $propertyName
                : $position === $parameterPosition;

            if ($fillsSameProperty) {
                $value->setAttribute(self::IS_PROMOTED_PROPERTY_COPY, true);
            }
        }
    }

    /**
     * Promoted constructor parameters that no other code consumes: no hook, no usage in the constructor body.
     *
     * @return array<string, int>
     */
    private function getCopyOnlyParameterPositions(ClassLike $class): array
    {
        $constructor = $class->getMethod('__construct');

        if ($constructor === null || $constructor->stmts === null) {
            return [];
        }

        $nodeFinder = new NodeFinder();
        $readsUnknownVariable = $nodeFinder->findFirst(
            $constructor->stmts,
            static fn (Node $node): bool => ($node instanceof Variable && !is_string($node->name))
                || $node instanceof Include_
                || $node instanceof Eval_
                || ($node instanceof FuncCall && (!$node->name instanceof Name || in_array($node->name->toLowerString(), self::FUNCTIONS_READING_ANY_VARIABLE, true))),
        ) !== null;

        if ($readsUnknownVariable) {
            return [];
        }

        $usedVariables = [];

        foreach ($nodeFinder->findInstanceOf($constructor->stmts, Variable::class) as $variable) {
            $usedVariables[] = $variable->name;
        }

        $positions = [];

        foreach (array_values($constructor->params) as $position => $param) {
            if (!$param->isPromoted() || $param->byRef || $param->hooks !== []) {
                continue;
            }

            if (!$param->var instanceof Variable || !is_string($param->var->name) || in_array($param->var->name, $usedVariables, true)) {
                continue;
            }

            $positions[$param->var->name] = $position;
        }

        return $positions;
    }

}
